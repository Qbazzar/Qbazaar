<?php

declare(strict_types=1);

use App\Enums\AccountType;
use App\Enums\AdStatus;
use App\Models\Ad;
use Database\Seeders\CategorySeeder;
use Database\Seeders\LoadTest\LoadFixtureException;
use Database\Seeders\LoadTest\LoadFixtureGenerator;
use Database\Seeders\LoadTest\LoadFixtureIds;
use Database\Seeders\LoadTest\LoadFixtureOptions;
use Database\Seeders\LocationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\PendingCommand;

use function Pest\Laravel\artisan;
use function Pest\Laravel\getJson;
use function Pest\Laravel\seed;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');

    seed([CategorySeeder::class, LocationSeeder::class]);
});

/**
 * @param array<string, int|float|string> $options
 */
function loadFixtures(array $options): PendingCommand
{
    $command = artisan('qbazaar:load-fixtures', $options);
    assert($command instanceof PendingCommand);

    return $command;
}

function fixtureUsers(): int
{
    return DB::table('users')->where('email', 'like', '%@' . LoadFixtureIds::EMAIL_DOMAIN)->count();
}

/**
 * @return list<string>
 */
function fixtureAdIds(): array
{
    return array_values(DB::table('ads')->orderBy('id')->pluck('id')->map(static fn (mixed $id): string => (string) $id)->all());
}

it('writes members, business profiles, listings and their photo rows at the requested scale', function (): void {
    loadFixtures(['--ads' => 40, '--users' => 8, '--media-per-ad' => 3, '--business-share' => 0.25, '--chunk' => 15])->assertSuccessful();

    expect(fixtureUsers())->toBe(8)
        ->and(DB::table('business_profiles')->count())->toBe(2)
        ->and(DB::table('ads')->count())->toBe(40)
        ->and(DB::table('ads')->whereNotIn('user_id', DB::table('users')->select('id'))->exists())->toBeFalse()
        ->and(DB::table('ads')->where('status', AdStatus::ACTIVE->value)->count())
        ->toBe((int) DB::table('users')->sum('active_ads_count'));

    $photosPerAd = DB::table('media')
        ->where('model_type', (new Ad)->getMorphClass())
        ->groupBy('model_id')
        ->selectRaw('COUNT(*) as photos')
        ->pluck('photos')
        ->map(static fn (mixed $count): int => (int) $count);

    expect($photosPerAd)->toHaveCount(40)
        ->and($photosPerAd->min())->toBeGreaterThanOrEqual(1)
        ->and($photosPerAd->max())->toBeLessThanOrEqual(5);

    $businessIds = DB::table('users')->where('account_type', AccountType::BUSINESS->value)->pluck('id');
    expect(DB::table('ads')->whereIn('user_id', $businessIds)->where('seller_type', '!=', AccountType::BUSINESS->value)->exists())->toBeFalse();
});

it('serves the fixtures through the public API like any listing', function (): void {
    loadFixtures(['--ads' => 30, '--users' => 6, '--media-per-ad' => 2])->assertSuccessful();

    $ad = Ad::query()->where('status', AdStatus::ACTIVE->value)->orderBy('id')->firstOrFail();
    $photos = DB::table('media')->where('model_id', $ad->id)->count();

    getJson('/api/v1/ads')->assertOk()->assertJsonPath('success', true);
    getJson("/api/v1/ads/{$ad->id}")->assertOk()->assertJsonCount($photos, 'data.images');
    getJson("/api/v1/users/{$ad->user_id}/ads")->assertOk();
    getJson("/api/v1/users/{$ad->user_id}/public-profile")->assertOk();
});

it('gives the same rows for the same run and seed, and resumes where a run stopped', function (): void {
    loadFixtures(['--ads' => 10, '--users' => 5, '--chunk' => 4])->assertSuccessful();
    $firstRun = fixtureAdIds();

    loadFixtures(['--ads' => 25, '--users' => 5, '--chunk' => 4])->assertSuccessful();
    $media = DB::table('media')->count();
    loadFixtures(['--ads' => 25, '--users' => 5, '--chunk' => 4])->assertSuccessful();

    $ids = new LoadFixtureIds(seed: 974, run: 1);
    $expected = array_map($ids->ad(...), range(0, 24));
    sort($expected);

    expect(fixtureAdIds())->toBe($expected)
        ->and(array_intersect($firstRun, fixtureAdIds()))->toBe($firstRun)
        ->and(fixtureUsers())->toBe(5)
        ->and(DB::table('media')->count())->toBe($media);
});

it('refuses to continue a run with another seed', function (): void {
    loadFixtures(['--ads' => 5, '--users' => 2, '--seed' => 1])->assertSuccessful();

    loadFixtures(['--ads' => 5, '--users' => 2, '--seed' => 2])
        ->expectsOutputToContain('already exists with another --seed')
        ->assertFailed();

    expect(fixtureUsers())->toBe(2);
});

it('refuses to run in production, with no way around it', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    loadFixtures(['--ads' => 5, '--users' => 2])->assertFailed();

    expect(fixtureUsers())->toBe(0)
        ->and(fn () => app(LoadFixtureGenerator::class)->run(new LoadFixtureOptions(ads: 5, users: 2)))
        ->toThrow(LoadFixtureException::class, 'never generated in production');
});

it('rejects options outside their range', function (array $options): void {
    loadFixtures(['--ads' => 5, ...$options])->assertExitCode(2);

    expect(fixtureUsers())->toBe(0);
})->with([
    'run 0' => [['--run' => 0]],
    'run 10' => [['--run' => 10]],
    'no listings' => [['--ads' => 0]],
    'too many photos' => [['--media-per-ad' => 11]],
    'share above 1' => [['--business-share' => 1.5]],
]);
