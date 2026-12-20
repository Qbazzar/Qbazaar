<?php

declare(strict_types=1);

use App\Models\Ad;
use App\Models\AdPromotion;
use App\Models\Category;
use App\Models\Conversation;
use App\Models\Location;
use App\Models\Message;
use App\Models\Order;
use App\Models\Report;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesAds;

uses(RefreshDatabase::class, CreatesAds::class);

beforeEach(function (): void {
    Storage::fake('public');
    config(['scout.driver' => null, 'qbazaar.retention.deleted_ads_days' => 90]);

    $this->seedReferenceData();
    $this->seller = User::factory()->create();
});

function deletedAdOf(User $seller, int $daysAgo): Ad
{
    $ad = Ad::factory()->create([
        'user_id' => $seller->id,
        'category_id' => Category::query()->value('id'),
        'location_id' => Location::query()->value('id'),
    ]);
    $ad->delete();
    Ad::withTrashed()->whereKey($ad->id)->toBase()->update(['deleted_at' => now()->subDays($daysAgo)]);

    return $ad;
}

it('purges ads deleted past the retention window together with their files', function (): void {
    $old = deletedAdOf($this->seller, 91);
    $media = $old->addMedia(UploadedFile::fake()->image('p.jpg'))->toMediaCollection('images');
    $path = $media->getPathRelativeToRoot();
    $recent = deletedAdOf($this->seller, 10);

    Artisan::call('model:prune', ['--model' => [Ad::class], '--chunk' => 100]);

    expect(Ad::withTrashed()->whereKey($old->id)->exists())->toBeFalse()
        ->and(Ad::withTrashed()->whereKey($recent->id)->exists())->toBeTrue()
        ->and(Storage::disk('public')->exists($path))->toBeFalse();
});

it('keeps a deleted ad that still has an order', function (): void {
    $ad = deletedAdOf($this->seller, 200);
    Order::factory()->create(['ad_id' => $ad->id, 'seller_id' => $this->seller->id]);

    Artisan::call('model:prune', ['--model' => [Ad::class]]);

    expect(Ad::withTrashed()->whereKey($ad->id)->exists())->toBeTrue();
});

function purgeOldAds(): void
{
    Artisan::call('model:prune', ['--model' => [Ad::class]]);
}

it('keeps a deleted ad whose conversation and messages would cascade away', function (): void {
    $ad = deletedAdOf($this->seller, 200);
    $conversation = Conversation::factory()->create(['ad_id' => $ad->id, 'seller_id' => $this->seller->id]);
    Message::factory()->create(['conversation_id' => $conversation->id, 'sender_id' => $this->seller->id]);

    purgeOldAds();

    expect(Ad::withTrashed()->whereKey($ad->id)->exists())->toBeTrue()
        ->and(Message::query()->where('conversation_id', $conversation->id)->count())->toBe(1);
});

it('keeps a deleted ad that has a promotion record', function (): void {
    $ad = deletedAdOf($this->seller, 200);
    AdPromotion::factory()->create(['ad_id' => $ad->id, 'user_id' => $this->seller->id]);

    purgeOldAds();

    expect(Ad::withTrashed()->whereKey($ad->id)->exists())->toBeTrue();
});

it('keeps a deleted ad that was reported', function (): void {
    $ad = deletedAdOf($this->seller, 200);
    Report::factory()->create(['target_type' => 'ad', 'target_id' => $ad->id]);

    purgeOldAds();

    expect(Ad::withTrashed()->whereKey($ad->id)->exists())->toBeTrue();
});

it('keeps a deleted ad that carries a moderation sanction', function (): void {
    $ad = deletedAdOf($this->seller, 200);
    DB::table('moderation_sanctions')->insert([
        'id' => (string) Str::ulid(),
        'subject_type' => 'ad',
        'subject_id' => $ad->id,
        'action' => 'ad_removed',
        'reason' => 'spam',
        'created_at' => now(),
    ]);

    purgeOldAds();

    expect(Ad::withTrashed()->whereKey($ad->id)->exists())->toBeTrue();
});

it('honours a configured retention window', function (): void {
    config(['qbazaar.retention.deleted_ads_days' => 5]);
    $ad = deletedAdOf($this->seller, 6);

    Artisan::call('model:prune', ['--model' => [Ad::class]]);

    expect(Ad::withTrashed()->whereKey($ad->id)->exists())->toBeFalse();
});

it('runs the purge and the pulse trim on the scheduler', function (): void {
    // The schedule is only built once the console application starts.
    Artisan::call('schedule:list');
    $names = collect(app(Schedule::class)->events())->map(fn ($event) => $event->description);

    expect($names)->toContain('ads.purge-deleted')->toContain('retention.prune-pulse');

    $purge = collect(app(Schedule::class)->events())->first(fn ($event) => $event->description === 'ads.purge-deleted');
    expect($purge?->expression)->toBe('20 3 * * *')->and($purge?->timezone)->toBe('Asia/Qatar');
});
