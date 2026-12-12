<?php

declare(strict_types=1);

use App\Enums\AdStatus;
use App\Enums\LedgerAccountType;
use App\Enums\LedgerTransactionType;
use App\Enums\PromotionPaymentMethod;
use App\Enums\PromotionRefundMode;
use App\Enums\PromotionStatus;
use App\Enums\PromotionType;
use App\Models\AdPromotion;
use App\Models\LedgerTransaction;
use App\Models\User;
use App\Services\Ledger\LedgerReconciler;
use App\Services\Promotions\PromotionLifecycleService;
use App\Services\Promotions\PromotionRefundCalculator;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

use Spatie\Activitylog\Models\Activity;
use Tests\Concerns\CreatesAds;
use Tests\Concerns\ManagesMoney;

uses(RefreshDatabase::class, CreatesAds::class, ManagesMoney::class);

beforeEach(function (): void {
    $this->withoutVite();
    $this->seedReferenceData();
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('super_admin');
    $this->owner = User::factory()->create();
    $this->ad = $this->makeAd($this->owner, ['status' => AdStatus::ACTIVE->value]);
    $this->lifecycle = app(PromotionLifecycleService::class);
});

function walletPromotion($test): AdPromotion
{
    (fn () => $this->fundWallet($this->owner, '80.00'))->call($test);

    return $test->lifecycle->purchase($test->owner, $test->ad, PromotionType::PREMIUM, PromotionPaymentMethod::WALLET, null);
}

function cancelPromotion(AdPromotion $promotion, ?string $reason = 'Misleading photos', string $mode = 'full', array $extra = [])
{
    return actingAs(test()->admin)->post('/admin/finance/promotions/' . $promotion->id . '/cancel', ['reason' => $reason, 'refund_mode' => $mode, ...$extra]);
}

function bankPaidActivePromotion($test): AdPromotion
{
    $promotion = $test->lifecycle->purchase($test->owner, $test->ad, PromotionType::PREMIUM, PromotionPaymentMethod::BANK_TRANSFER, 'TRX-7');
    actingAs($test->admin)->post('/admin/finance/promotions/' . $promotion->id . '/confirm')->assertRedirect();

    return $promotion->refresh();
}

function travelToMidTerm(AdPromotion $promotion): void
{
    test()->travelTo($promotion->starts_at->copy()->addSeconds((int) ($promotion->starts_at->diffInSeconds($promotion->ends_at) / 2)));
}

it('refunds a cancelled wallet-paid promotion to the seller wallet and removes its ranking', function (): void {
    $promotion = walletPromotion($this);
    $walletAfterPurchase = $this->balanceOf(LedgerAccountType::USER_WALLET, $this->owner);

    cancelPromotion($promotion)->assertRedirect()->assertSessionHas('status', __('admin.promotion_transfers.cancelled'));

    $promotion->refresh();

    expect($walletAfterPurchase)->toBe('30.00')
        ->and($promotion->status)->toBe(PromotionStatus::CANCELLED)
        ->and($promotion->cancellation_reason)->toBe('Misleading photos')
        ->and($promotion->cancelled_by)->toBe($this->admin->id)
        ->and($promotion->refunded_at)->not->toBeNull()
        ->and($promotion->open_slot)->toBeNull()
        ->and($this->balanceOf(LedgerAccountType::USER_WALLET, $this->owner))->toBe('80.00')
        ->and($this->balanceOf(LedgerAccountType::PLATFORM_REVENUE))->toBe('0.00')
        ->and($this->ad->fresh()->promotion_rank)->toBe(0);
});

it('refuses to refund the same promotion twice', function (): void {
    $promotion = walletPromotion($this);

    cancelPromotion($promotion)->assertRedirect();
    cancelPromotion($promotion)->assertSessionHas('error');

    expect($this->balanceOf(LedgerAccountType::USER_WALLET, $this->owner))->toBe('80.00')
        ->and(LedgerTransaction::query()->where('type', LedgerTransactionType::REFUND->value)->count())->toBe(1);
});

it('keeps the ledger balanced after a refund', function (): void {
    cancelPromotion(walletPromotion($this))->assertRedirect();

    $report = app(LedgerReconciler::class)->run();

    expect($report->isClean())->toBeTrue()
        ->and($report->totalDebits)->toBe($report->totalCredits);
});

it('writes the cancellation, its reason and the refund to the finance log', function (): void {
    cancelPromotion(walletPromotion($this))->assertRedirect();

    $entry = Activity::query()->where('log_name', 'finance')->where('event', 'cancelled')->sole();

    expect($entry->causer_id)->toBe($this->admin->id)
        ->and($entry->properties['reason'])->toBe('Misleading photos')
        ->and($entry->properties['refunded'])->toBeTrue()
        ->and($entry->properties['refund_mode'])->toBe('full')
        ->and($entry->properties['refunded_amount'])->toBe('50.00');
});

it('tells the seller about the cancellation and the refund', function (): void {
    cancelPromotion(walletPromotion($this))->assertRedirect();

    expect($this->owner->notifications()->where('data->category', 'promotion.cancelled_refunded')->count())->toBe(1);
});

it('needs a written reason to cancel', function (): void {
    $promotion = walletPromotion($this);

    cancelPromotion($promotion, '')->assertSessionHasErrors('reason');

    expect($promotion->refresh()->status)->toBe(PromotionStatus::ACTIVE)
        ->and($this->balanceOf(LedgerAccountType::USER_WALLET, $this->owner))->toBe('30.00');
});

it('cancels a pending transfer without booking or refunding anything', function (): void {
    $promotion = $this->lifecycle->purchase($this->owner, $this->ad, PromotionType::PREMIUM, PromotionPaymentMethod::BANK_TRANSFER, 'TRX-5');

    cancelPromotion($promotion)->assertRedirect();

    expect($promotion->refresh()->status)->toBe(PromotionStatus::CANCELLED)
        ->and($promotion->refunded_at)->toBeNull()
        ->and(LedgerTransaction::query()->count())->toBe(0);
});

it('only lets finance managers cancel a promotion', function (): void {
    $promotion = walletPromotion($this);

    $viewer = User::factory()->create();
    $viewer->assignRole('moderator');
    $viewer->givePermissionTo('finance.view');

    actingAs($viewer)->post('/admin/finance/promotions/' . $promotion->id . '/cancel', ['reason' => 'Because'])->assertForbidden();

    expect($promotion->refresh()->status)->toBe(PromotionStatus::ACTIVE);
});

it('will not confirm a transfer for an ad that is no longer listed', function (): void {
    $promotion = $this->lifecycle->purchase($this->owner, $this->ad, PromotionType::PREMIUM, PromotionPaymentMethod::BANK_TRANSFER, 'TRX-9');
    $this->ad->forceFill(['status' => AdStatus::SOLD->value])->save();

    actingAs($this->admin)->post('/admin/finance/promotions/' . $promotion->id . '/confirm')->assertSessionHas('error');

    expect($promotion->refresh()->status)->toBe(PromotionStatus::PENDING_PAYMENT)
        ->and(LedgerTransaction::query()->count())->toBe(0);

    actingAs($this->admin)->post('/admin/finance/promotions/' . $promotion->id . '/reject', ['reason' => 'Ad was sold'])->assertRedirect();
    expect($promotion->refresh()->status)->toBe(PromotionStatus::REJECTED);
});

it('refunds a bank-paid active promotion pro rata for the time left, by default', function (): void {
    $promotion = bankPaidActivePromotion($this);
    travelToMidTerm($promotion);

    cancelPromotion($promotion, mode: 'pro_rata')->assertRedirect();

    $promotion->refresh();
    $entry = Activity::query()->where('log_name', 'finance')->where('event', 'cancelled')->sole();

    expect($this->balanceOf(LedgerAccountType::USER_WALLET, $this->owner))->toBe('25.00')
        ->and($this->balanceOf(LedgerAccountType::PLATFORM_REVENUE))->toBe('25.00')
        ->and($promotion->refund_mode)->toBe('pro_rata')
        ->and($promotion->refunded_amount)->toBe('25.00')
        ->and($entry->properties['refund_mode'])->toBe('pro_rata')
        ->and($entry->properties['refunded_amount'])->toBe('25.00')
        ->and($entry->causer_id)->toBe($this->admin->id)
        ->and(app(LedgerReconciler::class)->run()->isClean())->toBeTrue();
});

it('tells the seller the amount really refunded', function (): void {
    $promotion = bankPaidActivePromotion($this);
    travelToMidTerm($promotion);

    cancelPromotion($promotion, mode: 'pro_rata')->assertRedirect();

    $notice = $this->owner->notifications()->where('data->category', 'promotion.cancelled_refunded')->sole();

    expect(json_encode($notice->data))->toContain('25.00');
});

it('refunds everything on the full-refund option, even late in the term', function (): void {
    $promotion = bankPaidActivePromotion($this);
    travelToMidTerm($promotion);

    cancelPromotion($promotion, 'Our mistake: wrong placement', 'full')->assertRedirect();

    expect($this->balanceOf(LedgerAccountType::USER_WALLET, $this->owner))->toBe('50.00')
        ->and($promotion->refresh()->refund_mode)->toBe('full');
});

it('does not refund twice when the same promotion is cancelled again', function (): void {
    $promotion = bankPaidActivePromotion($this);
    travelToMidTerm($promotion);

    cancelPromotion($promotion, mode: 'pro_rata')->assertRedirect();
    cancelPromotion($promotion, mode: 'full')->assertSessionHas('error');

    expect($this->balanceOf(LedgerAccountType::USER_WALLET, $this->owner))->toBe('25.00')
        ->and(LedgerTransaction::query()->where('type', LedgerTransactionType::REFUND->value)->count())->toBe(1);
});

it('refunds in full when the promotion has not started yet', function (): void {
    $promotion = bankPaidActivePromotion($this);
    $promotion->forceFill(['starts_at' => now()->addDay(), 'ends_at' => now()->addDays(8)])->save();

    cancelPromotion($promotion, mode: 'pro_rata')->assertRedirect();

    expect($this->balanceOf(LedgerAccountType::USER_WALLET, $this->owner))->toBe('50.00');
});

it('asks the admin to look again when the amount they confirmed is out of date', function (): void {
    $promotion = bankPaidActivePromotion($this);
    travelToMidTerm($promotion);

    cancelPromotion($promotion, mode: 'pro_rata', extra: ['quoted_pro_rata' => '40.00'])->assertSessionHas('error');

    expect($promotion->refresh()->status)->toBe(PromotionStatus::ACTIVE)
        ->and(LedgerTransaction::query()->where('type', LedgerTransactionType::REFUND->value)->count())->toBe(0);
});

it('pays the amount the admin confirmed when the clock moved it by a few cents', function (): void {
    $promotion = bankPaidActivePromotion($this);
    travelToMidTerm($promotion);

    cancelPromotion($promotion, mode: 'pro_rata', extra: ['quoted_pro_rata' => '25.10'])->assertRedirect();

    expect($this->balanceOf(LedgerAccountType::USER_WALLET, $this->owner))->toBe('25.10');
});

it('rounds a pro rata refund down to the smallest unit and never goes below zero or above the price', function (): void {
    $this->travelTo(now()->startOfSecond());
    $promotion = new AdPromotion;
    $promotion->forceFill(['price' => '50.00', 'starts_at' => now()->subSeconds(2), 'ends_at' => now()->addSeconds(1)]);
    $calculator = app(PromotionRefundCalculator::class);

    expect($calculator->amount($promotion, PromotionRefundMode::PRO_RATA, now()))->toBe('16.66');

    $promotion->forceFill(['ends_at' => now()->subSecond()]);
    expect($calculator->amount($promotion, PromotionRefundMode::PRO_RATA, now()))->toBe('0.00');

    $promotion->forceFill(['starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2)]);
    expect($calculator->amount($promotion, PromotionRefundMode::PRO_RATA, now()))->toBe('50.00');
});
