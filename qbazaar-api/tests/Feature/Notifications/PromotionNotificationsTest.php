<?php

declare(strict_types=1);

use App\Data\Account\NotificationPreferences;
use App\Enums\AdStatus;
use App\Enums\Language;
use App\Enums\PromotionNotice;
use App\Enums\PromotionPaymentMethod;
use App\Enums\PromotionStatus;
use App\Enums\PromotionType;
use App\Enums\QueueName;
use App\Events\Promotions\PromotionActivated;
use App\Events\Promotions\PromotionExpired;
use App\Events\Promotions\PromotionRejected;
use App\Exceptions\DomainException;
use App\Models\AdPromotion;
use App\Models\DeviceToken;
use App\Models\User;
use App\Notifications\Channels\PushChannel;
use App\Notifications\Promotions\PromotionActivityNotification;
use App\Services\Promotions\PromotionLifecycleService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\CreatesAds;
use Tests\Concerns\ManagesMoney;

uses(RefreshDatabase::class, CreatesAds::class, ManagesMoney::class);

/**
 * What the seller hears about a promotion they bought.
 */
beforeEach(function (): void {
    Notification::fake();
    $this->seedReferenceData();
    $this->owner = User::factory()->create();
    $this->ad = $this->makeAd($this->owner, ['status' => AdStatus::ACTIVE->value, 'title' => 'Blue bike']);
});

/**
 * @return list<string>
 */
function promotionNoticesFor(User $user): array
{
    return Notification::sent($user, PromotionActivityNotification::class)
        ->map(fn (PromotionActivityNotification $notification): string => $notification->notice->value)
        ->all();
}

function boughtPromotion(object $test, PromotionPaymentMethod $method = PromotionPaymentMethod::BANK_TRANSFER): AdPromotion
{
    return AdPromotion::factory()->create([
        'ad_id' => $test->ad->id,
        'user_id' => $test->owner->id,
        'payment_method' => $method->value,
        'status' => PromotionStatus::ACTIVE->value,
    ]);
}

it('tells the seller when an admin confirmed the transfer, once', function (): void {
    $promotion = boughtPromotion($this);

    PromotionActivated::dispatch($promotion);

    expect(promotionNoticesFor($this->owner))->toBe([PromotionNotice::ACTIVATED->value]);
});

it('does not announce a wallet purchase the seller made a moment ago', function (): void {
    PromotionActivated::dispatch(boughtPromotion($this, PromotionPaymentMethod::WALLET));

    expect(promotionNoticesFor($this->owner))->toBe([]);
});

it('tells the seller about an expiry and a rejected transfer', function (): void {
    $promotion = boughtPromotion($this);

    PromotionExpired::dispatch($promotion);
    PromotionRejected::dispatch($promotion);

    expect(promotionNoticesFor($this->owner))->toBe([PromotionNotice::EXPIRED->value, PromotionNotice::REJECTED->value]);
});

it('keeps the ad title when the ad is gone before the notice is built', function (): void {
    $promotion = boughtPromotion($this);
    $this->ad->delete();

    PromotionExpired::dispatch($promotion);

    expect(Notification::sent($this->owner, PromotionActivityNotification::class)->first()->adTitle)->toBe('Blue bike');
});

it('delivers on the notifications queue and leaves out the channels the seller muted', function (): void {
    $seller = User::factory()->create([
        'notification_preferences' => NotificationPreferences::defaults()->with(email: ['listing_updates' => false]),
    ]);
    $notification = new PromotionActivityNotification(PromotionNotice::EXPIRED, boughtPromotion($this), 'Blue bike');

    expect($notification->via($seller))->toBe(['database'])
        ->and($notification->via($this->owner))->toBe(['mail', 'database'])
        ->and($notification->viaQueues()['mail'])->toBe(QueueName::NOTIFICATIONS->value);
});

it('notifies exactly once through the real lifecycle when the transfer is confirmed twice', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $lifecycle = app(PromotionLifecycleService::class);
    $promotion = $lifecycle->purchase($this->owner, $this->ad, PromotionType::HIGHLIGHT, PromotionPaymentMethod::BANK_TRANSFER, 'TRX-1');

    $lifecycle->confirmTransfer($promotion, $admin);
    expect(fn () => $lifecycle->confirmTransfer($promotion, $admin))->toThrow(DomainException::class);

    expect(promotionNoticesFor($this->owner))->toBe([PromotionNotice::ACTIVATED->value]);
});

it('words each notice in the seller language, the same in the inbox, the email and the push', function (PromotionNotice $notice, Language $language, string $title, string $body): void {
    Notification::swap(new ChannelManager(app()));
    config()->set('firebase.projects.app.credentials', '{"type":"service_account"}');
    $seller = User::factory()->create(['language' => $language]);
    DeviceToken::factory()->create(['user_id' => $seller->id, 'platform' => 'android']);
    $promotion = AdPromotion::factory()->create([
        'ad_id' => $this->ad->id,
        'user_id' => $seller->id,
        'rejection_reason' => 'The reference was not found.',
    ]);
    $notification = new PromotionActivityNotification($notice, $promotion, 'Blue bike');
    $ctaUrl = rtrim((string) config('qbazaar.web_url'), '/') . '/account/promotions';

    $seller->notifyNow($notification, ['database']);

    $inbox = json_decode((string) DB::table('notifications')->where('notifiable_id', $seller->id)->value('data'), true);
    $mail = $notification->toMail($seller);
    $push = $notification->toPush($seller);

    expect($notification->via($seller))->toBe(['mail', 'database', PushChannel::class])
        ->and($inbox)->toBe([
            'category' => $notice->category(),
            'title' => $title,
            'body' => $body,
            'cta_url' => $ctaUrl,
            'icon' => 'sparkles',
            'promotion_id' => $promotion->id,
            'ad_id' => $this->ad->id,
        ])
        ->and($mail->subject)->toBe($title)
        ->and($mail->introLines)->toBe([$body])
        ->and($mail->greeting)->toBe(__('messages.activity_notifications.greeting', ['name' => $seller->full_name], $language->value))
        ->and($mail->outroLines)->toBe([__('messages.activity_notifications.not_recognised', [], $language->value)])
        ->and($mail->actionUrl)->toBe($ctaUrl)
        ->and($push->title)->toBe($title)
        ->and($push->body)->toBe($body)
        ->and($push->appData())->toBe([
            'title' => $title,
            'body' => $body,
            'category' => $notice->category(),
            'cta_url' => $ctaUrl,
            'promotion_id' => $promotion->id,
            'ad_id' => $this->ad->id,
        ]);
})->with([
    'activated, English' => [PromotionNotice::ACTIVATED, Language::ENGLISH, 'Your promotion is live', 'We received your transfer: "Blue bike" is promoted (Highlight) for 7 days.'],
    'activated, Arabic' => [PromotionNotice::ACTIVATED, Language::ARABIC, 'ترويجك فعّال الآن', 'استلمنا تحويلك: "Blue bike" مروَّج (تمييز) لمدة 7 يوماً.'],
    'expired, English' => [PromotionNotice::EXPIRED, Language::ENGLISH, 'Your promotion ended', 'The Highlight promotion of "Blue bike" has ended.'],
    'expired, Arabic' => [PromotionNotice::EXPIRED, Language::ARABIC, 'انتهى ترويجك', 'انتهى ترويج تمييز لـ "Blue bike".'],
    'rejected, English' => [PromotionNotice::REJECTED, Language::ENGLISH, 'Promotion payment not confirmed', 'We could not confirm your transfer of 15.00 QAR for "Blue bike". The reference was not found.'],
    'rejected, Arabic' => [PromotionNotice::REJECTED, Language::ARABIC, 'لم يتم تأكيد دفعة الترويج', 'لم نتمكن من تأكيد تحويلك بقيمة 15.00 QAR لـ "Blue bike". The reference was not found.'],
]);

/*
 * The app's store builds hide paid promotion (Apple and Google billing
 * rules), and these texts reach the phone as a push and in its inbox.
 */
it('only reports the promotion status, never asks the seller to buy or promote again', function (string $locale): void {
    $texts = collect(trans('messages.promotion_notifications', [], $locale))->flatten()->implode(' ');

    expect($texts)->not->toBeEmpty()
        ->not->toMatch('/again|stay on top|buy|مجدد|المقدمة|اشتر/iu');
})->with(['en', 'ar']);
