<?php

declare(strict_types=1);

use App\Models\Ad;
use App\Models\Category;
use App\Models\Location;
use App\Models\Order;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\artisan;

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

    artisan('model:prune', ['--model' => [Ad::class], '--chunk' => 100])->assertSuccessful();

    expect(Ad::withTrashed()->whereKey($old->id)->exists())->toBeFalse()
        ->and(Ad::withTrashed()->whereKey($recent->id)->exists())->toBeTrue()
        ->and(Storage::disk('public')->exists($path))->toBeFalse();
});

it('keeps a deleted ad that still has an order', function (): void {
    $ad = deletedAdOf($this->seller, 200);
    Order::factory()->create(['ad_id' => $ad->id, 'seller_id' => $this->seller->id]);

    artisan('model:prune', ['--model' => [Ad::class]])->assertSuccessful();

    expect(Ad::withTrashed()->whereKey($ad->id)->exists())->toBeTrue();
});

it('honours a configured retention window', function (): void {
    config(['qbazaar.retention.deleted_ads_days' => 5]);
    $ad = deletedAdOf($this->seller, 6);

    artisan('model:prune', ['--model' => [Ad::class]])->assertSuccessful();

    expect(Ad::withTrashed()->whereKey($ad->id)->exists())->toBeFalse();
});

it('runs the purge and the pulse trim on the scheduler', function (): void {
    // The schedule is only built once the console application starts.
    artisan('schedule:list');
    $names = collect(app(Schedule::class)->events())->map(fn ($event) => $event->description);

    expect($names)->toContain('ads.purge-deleted')->toContain('retention.prune-pulse');
});
