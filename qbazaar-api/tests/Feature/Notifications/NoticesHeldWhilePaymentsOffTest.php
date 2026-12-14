<?php

declare(strict_types=1);

use App\Enums\OrderNotice;
use App\Exceptions\ErrorCode;
use App\Models\Order;
use App\Models\User;
use App\Notifications\Account\AccountDeletionOnHoldNotification;
use App\Notifications\Orders\OrderActivityNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;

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
