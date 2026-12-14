<?php

declare(strict_types=1);

use App\Enums\FinanceNotice;
use App\Enums\OrderNotice;
use App\Enums\PromotionNotice;
use App\Exceptions\ErrorCode;
use App\Models\AdPromotion;
use App\Models\Order;
use App\Models\User;
use App\Notifications\Account\AccountDeletionOnHoldNotification;
use App\Notifications\Finance\WalletActivityNotification;
use App\Notifications\Orders\OrderActivityNotification;
use App\Notifications\Promotions\PromotionActivityNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

/**
 * A notice queued while payments were on must not go out once they are off. Laravel's queued
 * job hands the worker the channels chosen at dispatch, so the send-time hook is shouldSend().
 */
function paymentsSwitchedTo(bool $on): void
{
    config(['qbazaar.payments.enabled' => $on]);
}

function orderNotice(OrderNotice $notice): OrderActivityNotification
{
    return new OrderActivityNotification($notice, Order::factory()->make(['ad_id' => null]));
}

describe('the commission-due order notice', function (): void {
    it('is sent while payments are on', function (): void {
        paymentsSwitchedTo(true);
        $notice = orderNotice(OrderNotice::COMMISSION_DUE);

        expect($notice->shouldSend(User::factory()->create(), 'mail'))->toBeTrue()
            ->and($notice->via(User::factory()->create()))->toContain('database');
    });

    it('is dropped at send time and not queued while payments are off', function (): void {
        paymentsSwitchedTo(false);
        $notice = orderNotice(OrderNotice::COMMISSION_DUE);

        expect($notice->shouldSend(User::factory()->create(), 'mail'))->toBeFalse()
            ->and($notice->via(User::factory()->create()))->toBe([]);
    });

    it('leaves every other order notice alone while payments are off', function (): void {
        paymentsSwitchedTo(false);
        $user = User::factory()->create();

        foreach (OrderNotice::cases() as $case) {
            if ($case === OrderNotice::COMMISSION_DUE) {
                continue;
            }
            expect(orderNotice($case)->shouldSend($user, 'mail'))->toBeTrue()
                ->and(orderNotice($case)->via($user))->toContain('database');
        }
    });
});

describe('the account-deletion on-hold notice', function (): void {
    it('is sent while payments are on', function (): void {
        paymentsSwitchedTo(true);
        $notice = new AccountDeletionOnHoldNotification(ErrorCode::ACCOUNT_DEBT_OUTSTANDING, ['amount' => '5.00']);

        expect($notice->shouldSend(User::factory()->create(), 'mail'))->toBeTrue()
            ->and($notice->via(User::factory()->create()))->toContain('database');
    });

    it('is dropped for a money reason while payments are off', function (): void {
        paymentsSwitchedTo(false);
        $user = User::factory()->create();

        foreach ([ErrorCode::ACCOUNT_DEBT_OUTSTANDING, ErrorCode::ACCOUNT_WALLET_NOT_EMPTY, ErrorCode::ACCOUNT_PAYOUT_PENDING] as $reason) {
            $notice = new AccountDeletionOnHoldNotification($reason);

            expect($notice->shouldSend($user, 'mail'))->toBeFalse()
                ->and($notice->via($user))->toBe([]);
        }
    });

    it('still tells the user about an open order while payments are off', function (): void {
        paymentsSwitchedTo(false);
        $user = User::factory()->create();
        $notice = new AccountDeletionOnHoldNotification(ErrorCode::ACCOUNT_HAS_OPEN_ORDER);

        expect($notice->shouldSend($user, 'mail'))->toBeTrue()
            ->and($notice->via($user))->toContain('database');
    });
});

describe('the wallet and promotion notices', function (): void {
    /**
     * @return array<string, Closure(): Illuminate\Notifications\Notification>
     */
    function moneyNotices(): array
    {
        return [
            'wallet' => fn () => new WalletActivityNotification(FinanceNotice::WITHDRAWAL_PAID, 'rec-1', ['amount' => '5.00']),
            'promotion' => fn () => new PromotionActivityNotification(PromotionNotice::ACTIVATED, AdPromotion::factory()->make(['ad_id' => null]), 'Blue bike'),
        ];
    }

    it('are sent while payments are on', function (string $name): void {
        paymentsSwitchedTo(true);
        $user = User::factory()->create();
        $notice = moneyNotices()[$name]();

        expect($notice->shouldSend($user, 'mail'))->toBeTrue()
            ->and($notice->via($user))->toContain('database');
    })->with(['wallet', 'promotion']);

    it('are dropped while payments are off', function (string $name): void {
        paymentsSwitchedTo(false);
        $user = User::factory()->create();
        $notice = moneyNotices()[$name]();

        expect($notice->shouldSend($user, 'mail'))->toBeFalse()
            ->and($notice->via($user))->toBe([]);
    })->with(['wallet', 'promotion']);
});

describe('a notice queued while payments were on', function (): void {
    /**
     * Runs the queued jobs the way a worker does, after the switch was flipped.
     */
    function deliverQueuedAfterSwitching(Illuminate\Notifications\Notification $notice, User $user, bool $paymentsOn): void
    {
        Queue::fake();
        Mail::fake();
        paymentsSwitchedTo(true);
        Notification::send($user, $notice);
        paymentsSwitchedTo($paymentsOn);

        Queue::pushed(SendQueuedNotifications::class)
            ->each(fn (SendQueuedNotifications $job) => $job->handle(app(ChannelManager::class)));
    }

    it('is delivered when payments are still on', function (): void {
        $user = User::factory()->create();

        deliverQueuedAfterSwitching(new WalletActivityNotification(FinanceNotice::WITHDRAWAL_PAID, 'rec-1', ['amount' => '5.00']), $user, true);

        expect(DB::table('notifications')->count())->toBe(1);
    });

    it('is not delivered once payments are off', function (): void {
        $user = User::factory()->create();

        deliverQueuedAfterSwitching(new WalletActivityNotification(FinanceNotice::WITHDRAWAL_PAID, 'rec-1', ['amount' => '5.00']), $user, false);

        expect(DB::table('notifications')->count())->toBe(0);
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    });
});
