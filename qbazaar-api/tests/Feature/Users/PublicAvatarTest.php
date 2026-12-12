<?php

declare(strict_types=1);

use App\Models\Review;
use App\Models\User;
use App\Services\Users\FollowGraph;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\Concerns\BuildsBusyMarketplace;
use Tests\Concerns\CreatesAds;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class, CreatesAds::class, BuildsBusyMarketplace::class);

/*
 * A photo or logo a person uploads must be what everybody else sees on the
 * cards, lists and profile pages, not only the owner on the account page.
 */

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    config(['scout.driver' => null]);
    $this->seedReferenceData();

    $this->company = User::factory()->business()->create(['full_name' => 'Gulf Cameras']);
    $this->company->businessProfile()->forceCreate(['business_name' => 'Gulf Cameras Trading', 'featured_position' => 1]);
    $this->viewer = User::factory()->create();
    $this->blocked = User::factory()->business()->create();

    app(FollowGraph::class)->link($this->viewer, $this->company);
    app(FollowGraph::class)->link($this->company, $this->viewer);
    $this->viewer->blockedUsers()->attach($this->blocked->id);
    Review::query()->create([
        'ad_id' => $this->makeAd($this->viewer)->id,
        'seller_id' => $this->viewer->id,
        'reviewer_id' => $this->company->id,
        'rating' => 5,
    ]);
});

function uploadPictureAs(User $owner): void
{
    Sanctum::actingAs($owner, ['*']);
    postJson('/api/v1/uploads/avatar', ['avatar' => UploadedFile::fake()->image('logo.png', 600, 600)])->assertOk();
}

function removePictureAs(User $owner): void
{
    Sanctum::actingAs($owner, ['*']);
    deleteJson('/api/v1/uploads/avatar')->assertNoContent();
}

function rowOf(string $url, User $user): array
{
    return collect(getJson($url)->assertOk()->json('data'))->firstWhere('id', $user->id) ?? ['avatar_url' => 'missing'];
}

/** The company's picture in each public place, read as the viewer. */
function companyPictureAsSeenBy(User $viewer, User $company): array
{
    Sanctum::actingAs($viewer, ['*']);

    return [
        'home' => (collect(getJson('/api/v1/home')->assertOk()->json('data.featured_sellers'))->firstWhere('id', $company->id) ?? ['avatar_url' => 'missing'])['avatar_url'],
        'companies' => rowOf('/api/v1/companies', $company)['avatar_url'],
        'profile' => getJson("/api/v1/users/{$company->id}/public-profile")->assertOk()->json('data.avatar_url'),
        'following' => rowOf('/api/v1/account/following', $company)['avatar_url'],
        'followers' => rowOf('/api/v1/account/followers', $company)['avatar_url'],
        'reviews' => getJson("/api/v1/users/{$viewer->id}/reviews")->assertOk()->json('data.0.reviewer.avatar_url'),
    ];
}

it('shows an uploaded company logo on the home page, companies list, profile, following, followers and reviews', function (): void {
    uploadPictureAs($this->company);

    expect(companyPictureAsSeenBy($this->viewer, $this->company))
        ->each->toBeString()->each->not->toBe('missing');
});

it('shows an uploaded picture in the blocked list of the person who blocked the account', function (): void {
    uploadPictureAs($this->blocked);
    Sanctum::actingAs($this->viewer, ['*']);

    expect(rowOf('/api/v1/account/blocked-users', $this->blocked)['avatar_url'])->toBeString();
});

it('removes the logo from every public place once the owner deletes it', function (): void {
    uploadPictureAs($this->company);
    removePictureAs($this->company);

    expect(companyPictureAsSeenBy($this->viewer, $this->company))->each->toBeNull();
});

it('updates the cached home page the moment a company uploads or removes its logo', function (): void {
    expect(companyPictureAsSeenBy($this->viewer, $this->company)['home'])->toBeNull();

    uploadPictureAs($this->company);
    expect(companyPictureAsSeenBy($this->viewer, $this->company)['home'])->toBeString();

    removePictureAs($this->company);
    expect(companyPictureAsSeenBy($this->viewer, $this->company)['home'])->toBeNull();
});

it('still shows the old picture column for accounts that never uploaded a photo', function (): void {
    $this->company->forceFill(['avatar_url' => 'https://cdn.example.test/old.jpg'])->save();

    expect(companyPictureAsSeenBy($this->viewer, $this->company)['profile'])->toBe('https://cdn.example.test/old.jpg');
});

it('serves the original photo while the small version is not made yet, then the small one', function (): void {
    $user = User::factory()->create();
    $media = Media::query()->forceCreate([
        'model_type' => User::class, 'model_id' => $user->id, 'uuid' => (string) Str::uuid(),
        'collection_name' => 'avatar', 'name' => 'a', 'file_name' => 'a.jpg', 'mime_type' => 'image/jpeg',
        'disk' => 'public', 'conversions_disk' => 'public', 'size' => 1, 'manipulations' => [],
        'custom_properties' => [], 'generated_conversions' => [], 'responsive_images' => [], 'order_column' => 1,
    ]);

    expect($user->fresh()->publicAvatarUrl())->toEndWith('/a.jpg');

    $media->forceFill(['generated_conversions' => ['thumb' => true]])->save();

    expect($user->fresh()->publicAvatarUrl())->toContain('conversions')->toContain('thumb');
});

function queriesFor(string $url): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    getJson($url)->assertOk();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

it('keeps the number of queries the same for a page of two companies and a page of ten', function (): void {
    $this->busyBusinesses(2);
    $small = queriesFor('/api/v1/companies');
    $this->busyBusinesses(8);

    expect(queriesFor('/api/v1/companies'))->toBe($small);
});

it('keeps the query count of the following, followers, blocked and review lists the same however many rows they have', function (): void {
    $addRows = function (int $howMany): void {
        foreach ($this->busyBusinesses($howMany) as $company) {
            app(FollowGraph::class)->link($this->viewer, $company);
            app(FollowGraph::class)->link($company, $this->viewer);
            $this->viewer->blockedUsers()->syncWithoutDetaching([$company->id]);
            Review::query()->create(['seller_id' => $this->viewer->id, 'reviewer_id' => $company->id, 'ad_id' => $this->makeAd($this->viewer)->id, 'rating' => 4]);
        }
    };
    Sanctum::actingAs($this->viewer, ['*']);
    $urls = ['/api/v1/account/following', '/api/v1/account/followers', '/api/v1/account/blocked-users', "/api/v1/users/{$this->viewer->id}/reviews"];

    $addRows(2);
    $small = array_map('queriesFor', $urls);
    $addRows(8);

    expect(array_map('queriesFor', $urls))->toBe($small);
});
