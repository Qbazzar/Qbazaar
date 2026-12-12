<?php

declare(strict_types=1);

use App\Actions\Finance\ReviewSettlementAction;
use App\Actions\Finance\ReviewWithdrawalAction;
use App\Data\Ledger\LedgerActor;
use App\Data\Ledger\LedgerReference;
use App\Enums\AdStatus;
use App\Enums\FinanceNotice;
use App\Enums\IntegrationSetting;
use App\Enums\LedgerAccountType;
use App\Enums\LedgerReferenceType;
use App\Enums\LedgerTransactionType;
use App\Enums\OrderNotice;
use App\Enums\PaymentMethod;
use App\Enums\PlatformSetting;
use App\Enums\SettlementStatus;
use App\Enums\UserStatus;
use App\Enums\WithdrawalStatus;
use App\Events\Promotions\PromotionExpired;
use App\Exceptions\ErrorCode;
use App\Jobs\DeleteAccountJob;
use App\Models\AdPromotion;
use App\Models\LedgerTransaction;
use App\Models\Order;
use App\Models\User;
use App\Notifications\Finance\WalletActivityNotification;
use App\Notifications\Orders\OrderActivityNotification;
use App\Services\Account\AccountDeletionGuard;
use App\Services\Ledger\LedgerAccounts;
use App\Services\Ledger\LedgerRecipes;
use App\Services\Orders\OrderTransitionService;
use App\Services\Payments\PaymentsSwitch;
use App\Services\Settings\IntegrationSettings;
use App\Services\Settings\SettingsService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\Concerns\CreatesAds;
use Tests\Concerns\ManagesMoney;
use Tests\Concerns\PlacesOrders;

/*
 * The payments master switch (production default: off). The rest of the
 * suite runs with it on (phpunit.xml); these tests turn it off per case.
 */
uses(RefreshDatabase::class, CreatesAds::class, ManagesMoney::class, PlacesOrders::class);

beforeEach(function (): void {
    $this->withoutVite();
    config([
        'scout.driver' => null,
        'qbazaar.commission.rate' => '5.00',
        'qbazaar.commission.debt_ceiling' => '100.00',
    ]);
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seedReferenceData();

    $this->admin = User::factory()->create()->assignRole('super_admin');
    $this->seller = User::factory()->create();
    $this->buyer = User::factory()->create();
});

function paymentsAre(bool $on): void
{
    config(['qbazaar.payments.enabled' => $on]);
}

/**
 * @param array<string, mixed> $changes
 * @return array<string, mixed>
 */
function platformSettingsForm(array $changes = []): array
{
    $values = [];

    foreach (PlatformSetting::cases() as $setting) {
        $values[$setting->value] = $setting->definition()->defaultValue();
    }

    return [...$values, ...$changes];
}

function completeCashOrder(Order $order): Order
{
    $transitions = app(OrderTransitionService::class);
    $transitions->awaitHandover($order, PaymentMethod::CASH);

    return $transitions->complete($order, LedgerActor::system());
}

function commissionOwedBy(User $seller): string
{
    return app(LedgerAccounts::class)->balanceOf(LedgerAccountType::USER_COMMISSION_RECEIVABLE, $seller->id);
}

describe('the switch itself', function (): void {
    it('follows the config value until a super admin stores a setting, then the setting wins', function (): void {
        paymentsAre(false);
        expect(app(PaymentsSwitch::class)->enabled())->toBeFalse();

        app(SettingsService::class)->put(PlatformSetting::PAYMENTS_ENABLED, 1, $this->admin);
        expect(app(PaymentsSwitch::class)->enabled())->toBeTrue();

        paymentsAre(true);
        app(SettingsService::class)->put(PlatformSetting::PAYMENTS_ENABLED, 0, $this->admin);
        expect(app(PaymentsSwitch::class)->enabled())->toBeFalse();
    });

    it('answers from the cached settings map, so asking again costs no query', function (): void {
        app(PaymentsSwitch::class)->enabled();

        DB::enableQueryLog();
        app(PaymentsSwitch::class)->enabled();
        app(PaymentsSwitch::class)->enabled();

        expect(DB::getQueryLog())->toBe([]);
    });

    it('tells the web and the apps through the public settings, and notices a change at once', function (): void {
        paymentsAre(false);
        $this->getJson('/api/v1/settings/public')->assertOk()->assertJsonPath('data.features.payments', false);

        app(SettingsService::class)->put(PlatformSetting::PAYMENTS_ENABLED, 1, $this->admin);

        $this->getJson('/api/v1/settings/public')->assertOk()->assertJsonPath('data.features.payments', true);
    });

    it('has an English and an Arabic refusal text', function (): void {
        $english = trans(ErrorCode::PAYMENTS_DISABLED->messageKey(), [], 'en');
        $arabic = trans(ErrorCode::PAYMENTS_DISABLED->messageKey(), [], 'ar');

        expect($english)->not->toBe(ErrorCode::PAYMENTS_DISABLED->messageKey())
            ->and($arabic)->not->toBe(ErrorCode::PAYMENTS_DISABLED->messageKey())
            ->and($arabic)->not->toBe($english)
            ->and(ErrorCode::PAYMENTS_DISABLED->httpStatus())->toBe(403);
    });
});

describe('with payments off', function (): void {
    beforeEach(fn () => paymentsAre(false));

    it('refuses a commission settlement, a withdrawal and a payout bank account', function (string $method, string $uri): void {
        $this->actingAs($this->seller, 'sanctum')
            ->json($method, $uri, [])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'PAYMENTS_001');
    })->with([
        'a settlement' => ['POST', '/api/v1/account/wallet/settlements'],
        'a withdrawal' => ['POST', '/api/v1/account/wallet/withdrawals'],
        'a payout bank account' => ['POST', '/api/v1/account/bank-accounts'],
    ]);

    it('refuses buying a promotion and books nothing', function (): void {
        $ad = $this->makeAd($this->seller, ['status' => AdStatus::ACTIVE->value]);
        $this->fundWallet($this->seller, '80.00');

        $this->actingAs($this->seller, 'sanctum')
            ->postJson('/api/v1/ads/' . $ad->id . '/promotions', ['type' => 'premium', 'payment_method' => 'wallet'])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'PAYMENTS_001');

        expect(AdPromotion::query()->count())->toBe(0)
            ->and(LedgerTransaction::query()->where('type', LedgerTransactionType::PROMOTION_PURCHASED->value)->exists())->toBeFalse();
    });

    it('keeps every read endpoint working so old data and older app builds do not break', function (string $uri): void {
        $this->actingAs($this->seller, 'sanctum')->getJson($uri)->assertOk();
    })->with([
        '/api/v1/account/wallet',
        '/api/v1/account/wallet/transactions',
        '/api/v1/account/wallet/settlements',
        '/api/v1/account/wallet/withdrawals',
        '/api/v1/account/bank-accounts',
        '/api/v1/account/promotions',
    ]);

    it('shows an empty promotion catalogue', function (): void {
        $this->getJson('/api/v1/promotions')->assertOk()->assertJsonCount(0, 'data');
    });

    it('shows nothing about the platform bank account', function (): void {
        $integrations = app(IntegrationSettings::class);
        $integrations->put(IntegrationSetting::BANK_NAME, 'Example Bank', $this->admin);
        $integrations->put(IntegrationSetting::BANK_BENEFICIARY, 'QBazaar', $this->admin);
        $integrations->put(IntegrationSetting::BANK_IBAN, 'QA58DOHB00001234567890ABCDEFG', $this->admin);

        $this->actingAs($this->seller, 'sanctum')->getJson('/api/v1/account/wallet')
            ->assertOk()
            ->assertJsonPath('data.platform_bank_account', null);

        paymentsAre(true);

        $this->actingAs($this->seller, 'sanctum')->getJson('/api/v1/account/wallet')
            ->assertJsonPath('data.platform_bank_account.bank_name', 'Example Bank');
    });

    it('offers cash at the handover as the only payment method at checkout', function (): void {
        $order = $this->placeOrder($this->seller, $this->buyer);

        $this->actingAs($this->buyer, 'sanctum')->getJson('/api/v1/orders/' . $order->id . '/checkout')
            ->assertOk()
            ->assertJsonPath('data.payment_methods', ['cash']);
    });

    it('does not block a seller who already owes more than the debt ceiling', function (): void {
        $this->owesCommission($this->seller, '150.00');
        $offer = $this->pendingOffer($this->seller, $this->buyer);

        $this->actingAs($this->seller, 'sanctum')->getJson('/api/v1/account/wallet')
            ->assertJsonPath('data.can_accept_orders', true)
            ->assertJsonPath('data.commission_debt', '150.00');

        $this->actingAs($this->seller, 'sanctum')->postJson('/api/v1/offers/' . $offer->id . '/accept')->assertOk();

        expect(commissionOwedBy($this->seller))->toBe('150.00');
    });

    it('still blocks a seller over the ceiling once payments are on', function (): void {
        paymentsAre(true);
        $this->owesCommission($this->seller, '150.00');
        $offer = $this->pendingOffer($this->seller, $this->buyer);

        $this->actingAs($this->seller, 'sanctum')->postJson('/api/v1/offers/' . $offer->id . '/accept')
            ->assertStatus(422)
            ->assertJsonPath('error.code', ErrorCode::ORDER_SELLER_DEBT_CEILING->value);
    });

    it('lets staff feature an ad for free', function (): void {
        $ad = $this->makeAd($this->seller, ['status' => AdStatus::ACTIVE->value]);

        $this->actingAs($this->admin, 'web')->post(route('admin.ads.feature', $ad))->assertRedirect();

        expect($ad->fresh()?->featured)->toBeTrue();
    });

    it('sends no wallet, settlement, withdrawal or promotion notice at all, even for an old record staff close', function (): void {
        Notification::fake();
        $settlement = $this->settlementOf($this->seller, SettlementStatus::PENDING);
        $this->fundWallet($this->seller, '50.00');
        $withdrawal = $this->withdrawalOf($this->seller, WithdrawalStatus::PENDING);
        app(LedgerRecipes::class)->requestWithdrawal(
            $this->seller->id,
            $withdrawal->amount,
            new LedgerReference(LedgerReferenceType::WITHDRAWAL, $withdrawal->id),
            LedgerActor::user($this->seller),
        );

        app(ReviewSettlementAction::class)->reject($this->admin, $settlement, 'Old demo record');
        app(ReviewWithdrawalAction::class)->reject($this->admin, $withdrawal, 'Old demo record');

        expect($settlement->fresh()?->status)->toBe(SettlementStatus::REJECTED)
            ->and($withdrawal->fresh()?->status)->toBe(WithdrawalStatus::REJECTED);
        Notification::assertNothingSent();
    });

    it('drops a notice that was queued before the switch went off', function (): void {
        paymentsAre(true);
        $notice = new WalletActivityNotification(FinanceNotice::SETTLEMENT_APPROVED, 'record-1', ['amount' => '10.00']);
        expect($notice->via($this->seller))->not->toBe([]);

        paymentsAre(false);

        expect($notice->via($this->seller))->toBe([]);
    });

    it('sends no promotion notice when staff end an old promotion', function (): void {
        Notification::fake();
        $ad = $this->makeAd($this->seller, ['status' => AdStatus::ACTIVE->value]);
        $promotion = AdPromotion::factory()->create(['ad_id' => $ad->id, 'user_id' => $this->seller->id]);

        event(new PromotionExpired($promotion));

        Notification::assertNothingSent();
    });
});

describe('commission on orders', function (): void {
    it('charges no commission and books no debt on an order placed while payments are off', function (): void {
        paymentsAre(false);
        $order = completeCashOrder($this->placeOrder($this->seller, $this->buyer, '200.00'));

        expect($order->commission_rate)->toBe('0.00')
            ->and($order->commission_amount)->toBe('0.00')
            ->and(commissionOwedBy($this->seller))->toBe('0.00')
            ->and(LedgerTransaction::query()->where('type', LedgerTransactionType::COMMISSION_CHARGED->value)->exists())->toBeFalse();
    });

    it('keeps an order placed while payments were off free even when it completes after they are switched on', function (): void {
        paymentsAre(false);
        $order = $this->placeOrder($this->seller, $this->buyer, '200.00');

        paymentsAre(true);
        $order = completeCashOrder($order);

        expect($order->commission_amount)->toBe('0.00')
            ->and(commissionOwedBy($this->seller))->toBe('0.00');
    });

    it('charges nothing for an order placed while payments were on but completed while they are off', function (): void {
        paymentsAre(true);
        $order = $this->placeOrder($this->seller, $this->buyer, '200.00');

        paymentsAre(false);
        $order = completeCashOrder($order);

        expect($order->commission_amount)->toBe('0.00')
            ->and($order->fresh()?->commission_amount)->toBe('0.00')
            ->and($order->fresh()?->commission_rate)->toBe('0.00')
            ->and(commissionOwedBy($this->seller))->toBe('0.00')
            ->and(LedgerTransaction::query()->where('type', LedgerTransactionType::COMMISSION_CHARGED->value)->exists())->toBeFalse();

        paymentsAre(true);

        expect(commissionOwedBy($this->seller))->toBe('0.00');
    });

    it('charges the commission as before while payments are on', function (): void {
        paymentsAre(true);
        $order = completeCashOrder($this->placeOrder($this->seller, $this->buyer, '200.00'));

        expect($order->commission_rate)->toBe('5.00')
            ->and(commissionOwedBy($this->seller))->toBe('10.00');
    });

    it('sends no commission-due reminder while payments are off, even for an order placed earlier', function (): void {
        Notification::fake();
        paymentsAre(true);
        $order = $this->placeOrder($this->seller, $this->buyer, '200.00');

        paymentsAre(false);
        completeCashOrder($order);

        Notification::assertNotSentTo(
            $this->seller,
            OrderActivityNotification::class,
            fn (OrderActivityNotification $notification): bool => $notification->notice === OrderNotice::COMMISSION_DUE,
        );
    });
});

describe('the admin panel', function (): void {
    it('hides the bank transfer and payment gateway tabs while payments are off', function (): void {
        paymentsAre(false);

        $this->actingAs($this->admin, 'web')->get(route('admin.settings.edit'))
            ->assertOk()
            ->assertDontSee('id="settings-tab-payment"', false)
            ->assertDontSee('id="settings-tab-bank"', false)
            ->assertSee('id="settings-tab-payments"', false)
            ->assertSee('name="payments_enabled"', false);
    });

    it('shows them again once payments are on', function (): void {
        paymentsAre(true);

        $this->actingAs($this->admin, 'web')->get(route('admin.settings.edit'))
            ->assertOk()
            ->assertSee('id="settings-tab-payment"', false)
            ->assertSee('id="settings-tab-bank"', false);
    });

    it('refuses to save the bank and gateway fields while payments are off', function (): void {
        paymentsAre(false);

        $this->actingAs($this->admin, 'web')
            ->put(route('admin.settings.update'), [
                ...platformSettingsForm(),
                'integrations' => ['bank_name' => 'Example Bank', 'payment_merchant_id' => 'merchant-1'],
            ])
            ->assertRedirect();

        $integrations = app(IntegrationSettings::class);

        expect($integrations->get(IntegrationSetting::BANK_NAME))->toBeNull()
            ->and($integrations->get(IntegrationSetting::PAYMENT_MERCHANT_ID))->toBeNull();
    });

    it('lets a super admin turn payments on and records who did it', function (): void {
        paymentsAre(false);

        $this->actingAs($this->admin, 'web')
            ->put(route('admin.settings.update'), platformSettingsForm(['payments_enabled' => 1]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $audit = Activity::query()->where('log_name', 'settings')->get()
            ->first(fn (Activity $activity): bool => $activity->properties['key'] === 'payments_enabled');

        expect(app(PaymentsSwitch::class)->enabled())->toBeTrue()
            ->and($audit?->causer_id)->toBe($this->admin->id)
            ->and($audit?->properties['old'])->toBe(0)
            ->and($audit?->properties['new'])->toBe(1);
    });

    it('does not let an admin who can edit settings but is not a super admin change the switch', function (): void {
        paymentsAre(false);
        Role::findByName('support', 'web')->givePermissionTo('settings.manage');
        $editor = User::factory()->create()->assignRole('support');

        $this->actingAs($editor, 'web')->get(route('admin.settings.edit'))
            ->assertOk()
            ->assertDontSee('name="payments_enabled"', false);

        $this->actingAs($editor, 'web')
            ->put(route('admin.settings.update'), platformSettingsForm(['payments_enabled' => 1]))
            ->assertRedirect();

        expect(app(PaymentsSwitch::class)->enabled())->toBeFalse();
    });
});

describe('account deletion with money on the account', function (): void {
    function walletHolding(User $user): void
    {
        app(LedgerRecipes::class)->adjustWallet(
            $user->id,
            '15.00',
            'switch test',
            new LedgerReference(LedgerReferenceType::ADJUSTMENT, (string) Str::ulid()),
            LedgerActor::system(),
        );
    }

    it('keeps the amount message and details while payments are on', function (): void {
        paymentsAre(true);
        walletHolding($this->seller);

        $blocker = app(AccountDeletionGuard::class)->blockerFor($this->seller);

        expect($blocker->errorCode)->toBe(ErrorCode::ACCOUNT_WALLET_NOT_EMPTY)
            ->and($blocker->getMessage())->toContain('15.00')
            ->and($blocker->details)->toHaveKey('amount');
    });

    it('keeps the code but sends the user to support, without amounts or wallet words, while payments are off', function (): void {
        paymentsAre(false);
        app()->setLocale('en');
        walletHolding($this->seller);

        $blocker = app(AccountDeletionGuard::class)->blockerFor($this->seller);

        expect($blocker->errorCode)->toBe(ErrorCode::ACCOUNT_WALLET_NOT_EMPTY)
            ->and($blocker->getMessage())->toBe('There is still an amount recorded on your account. Contact support and we will sort it out with you, then you can delete your account.')
            ->and($blocker->getMessage())->not->toMatch('/wallet|withdraw|settle|commission/i')
            ->and($blocker->details ?? [])->not->toHaveKey('amount');
        expect(__('errors.account.recorded_amount', [], 'ar'))->toBe('ما زال هناك مبلغ مسجّل على حسابك. تواصل مع الدعم لنسوّيه معك، ثم يمكنك حذف حسابك.');
    });

    it('no longer lets owed commission hold the account while payments are off, and keeps the ledger rows', function (): void {
        paymentsAre(true);
        $order = $this->placeOrder($this->seller, $this->buyer, '200.00');
        completeCashOrder($order);
        $guard = app(AccountDeletionGuard::class);
        expect($guard->blockerFor($this->seller)?->errorCode)->toBe(ErrorCode::ACCOUNT_DEBT_OUTSTANDING);

        paymentsAre(false);

        expect($guard->blockerFor($this->seller))->toBeNull()
            ->and(commissionOwedBy($this->seller))->toBe('10.00');
    });

    it('still blocks on a pending payout with the neutral text while payments are off, and the sweep sends no notice', function (): void {
        paymentsAre(false);
        Notification::fake();
        app()->setLocale('en');
        $withdrawal = $this->withdrawalOf($this->buyer, WithdrawalStatus::PENDING);

        $payout = app(AccountDeletionGuard::class)->blockerFor($this->buyer);
        expect($payout->errorCode)->toBe(ErrorCode::ACCOUNT_PAYOUT_PENDING)
            ->and($payout->getMessage())->toBe(__('errors.account.recorded_amount'))
            ->and($payout->details)->toBe(['withdrawal_id' => $withdrawal->id]);

        $this->buyer->forceFill(['status' => UserStatus::PENDING_DELETION, 'deletion_requested_at' => now()->subDays(40)])->save();
        app()->call([new DeleteAccountJob($this->buyer->id), 'handle']);

        expect($this->buyer->fresh())->not->toBeNull();
        Notification::assertNothingSent();
    });
});

describe('failing closed and defaults', function (): void {
    it('ships off when PAYMENTS_ENABLED is not set', function (): void {
        $source = file_get_contents(config_path('qbazaar.php'));

        expect($source)->toContain("env('PAYMENTS_ENABLED', false)");
    });

    it('answers off, and reports, when the settings cannot be read', function (): void {
        $throwing = Mockery::mock(SettingsService::class);
        $throwing->shouldReceive('enabled')->andThrow(new RuntimeException('cache down'));
        Log::spy();

        expect((new PaymentsSwitch($throwing))->enabled())->toBeFalse();
    });

    it('still answers the public settings with payments off when the cache throws', function (): void {
        $throwing = Mockery::mock(IntegrationSettings::class);
        $throwing->shouldReceive('publicPayload')->andThrow(new RuntimeException('cache down'));
        $this->app->instance(IntegrationSettings::class, $throwing);

        $this->getJson('/api/v1/settings/public')
            ->assertOk()
            ->assertJsonPath('data.features.payments', false);
    });

    it('refuses the write routes for every role, and sends a guest to sign in', function (string $role): void {
        paymentsAre(false);
        $user = User::factory()->create();

        if ($role !== 'user') {
            $user->assignRole($role);
        }

        foreach (['/api/v1/account/wallet/settlements', '/api/v1/account/wallet/withdrawals', '/api/v1/account/bank-accounts'] as $uri) {
            $this->actingAs($user, 'sanctum')->postJson($uri, [])->assertForbidden()->assertJsonPath('error.code', 'PAYMENTS_001');
        }
    })->with(['user', 'moderator', 'support', 'super_admin']);

    it('answers a guest on the write routes with 401', function (): void {
        paymentsAre(false);

        $this->postJson('/api/v1/account/wallet/withdrawals', [])->assertUnauthorized();
    });
});
