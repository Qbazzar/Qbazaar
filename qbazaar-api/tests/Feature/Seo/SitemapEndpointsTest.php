<?php

declare(strict_types=1);

use App\Enums\AdStatus;
use App\Models\Ad;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Database\Seeders\LocationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\getJson;
use function Pest\Laravel\seed;

uses(RefreshDatabase::class);

/**
 * The ad and company chunks the web's sitemaps are built from.
 */
beforeEach(function (): void {
    config(['scout.driver' => null]);
    seed([CategorySeeder::class, LocationSeeder::class]);
});

/** @param array<string, mixed> $overrides */
function sitemapLiveAd(User $seller, string $publishedAt, array $overrides = []): string
{
    return Ad::factory()->create([
        'user_id' => $seller->id,
        'status' => AdStatus::ACTIVE->value,
        'published_at' => $publishedAt,
        'expires_at' => now()->addDays(30),
        ...$overrides,
    ])->id;
}

/** How many logged statements read the ads table. */
function sitemapAdQueryCount(): int
{
    $reads = 0;
    foreach (DB::getQueryLog() as $entry) {
        $sql = is_array($entry) && is_string($entry['query'] ?? null) ? $entry['query'] : '';
        if (preg_match('/\bfrom [`"]?ads\b/i', $sql) === 1) {
            $reads++;
        }
    }

    return $reads;
}

it('lists only publicly listed ads, oldest published first', function (): void {
    $seller = User::factory()->create();
    $older = sitemapLiveAd($seller, '2026-11-01 10:00:00');
    $newer = sitemapLiveAd($seller, '2026-11-02 10:00:00');
    sitemapLiveAd($seller, '2026-11-03 10:00:00', ['seller_active' => false]);
    Ad::factory()->create(['user_id' => $seller->id, 'status' => AdStatus::SOLD->value, 'published_at' => now()]);
    Ad::factory()->create(['user_id' => $seller->id, 'status' => AdStatus::DRAFT->value]);
    Ad::factory()->create(['user_id' => $seller->id, 'status' => AdStatus::EXPIRED->value, 'published_at' => now()->subDays(60)]);

    getJson('/api/v1/sitemap/ads')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $older)
        ->assertJsonPath('data.1.id', $newer)
        ->assertJsonPath('data.0.updated_at', fn (string $stamp): bool => strtotime($stamp) !== false)
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('meta.last_page', 1);
});

it('cuts the ads into chunks of the configured size', function (): void {
    config(['qbazaar.sitemap.chunk_size' => 2]);
    $seller = User::factory()->create();
    $ids = [
        sitemapLiveAd($seller, '2026-11-01 10:00:00'),
        sitemapLiveAd($seller, '2026-11-02 10:00:00'),
        sitemapLiveAd($seller, '2026-11-03 10:00:00'),
    ];

    getJson('/api/v1/sitemap/ads?page=2')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $ids[2])
        ->assertJsonPath('meta.current_page', 2)
        ->assertJsonPath('meta.per_page', 2)
        ->assertJsonPath('meta.last_page', 2)
        ->assertJsonPath('meta.total', 3);

    getJson('/api/v1/sitemap/ads?page=3')->assertOk()->assertJsonCount(0, 'data');
});

it('lists only active business accounts', function (): void {
    $shop = User::factory()->business()->create();
    User::factory()->create();
    User::factory()->business()->suspended()->create();

    getJson('/api/v1/sitemap/companies')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $shop->id)
        ->assertJsonPath('meta.total', 1);
});

it('rejects a chunk number that is not a positive integer', function (string $page): void {
    getJson("/api/v1/sitemap/ads?page={$page}")->assertStatus(422);
})->with(['0', '-1', 'abc', '1001']);

it('answers a repeated request from the cache, whatever the number of ads', function (): void {
    $seller = User::factory()->create();
    foreach (range(1, 5) as $day) {
        sitemapLiveAd($seller, "2026-11-0{$day} 10:00:00");
    }

    getJson('/api/v1/sitemap/ads')->assertOk()->assertJsonCount(5, 'data');

    DB::flushQueryLog();
    DB::enableQueryLog();
    getJson('/api/v1/sitemap/ads')->assertOk()->assertJsonCount(5, 'data');
    DB::disableQueryLog();

    expect(sitemapAdQueryCount())->toBe(0);
});

it('builds a chunk in two queries, whatever its size', function (): void {
    $seller = User::factory()->create();
    foreach (range(1, 6) as $day) {
        sitemapLiveAd($seller, "2026-11-0{$day} 10:00:00");
    }

    DB::flushQueryLog();
    DB::enableQueryLog();
    getJson('/api/v1/sitemap/ads')->assertOk()->assertJsonCount(6, 'data');
    DB::disableQueryLog();

    expect(sitemapAdQueryCount())->toBe(2);
});
