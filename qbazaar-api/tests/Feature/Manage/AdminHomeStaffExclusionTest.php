<?php

declare(strict_types=1);

use App\Enums\AccountType;
use App\Models\User;
use App\Services\Admin\Dashboard\DashboardPeriod;
use App\Services\Admin\Dashboard\DashboardStatsService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withoutVite();
    config(['scout.driver' => null]);
    Cache::flush();
    $this->seed(RolesAndPermissionsSeeder::class);
    Carbon::setTestNow('2026-10-12 12:00:00');
});

afterEach(fn () => Carbon::setTestNow());

function staffUser(string $role = 'super_admin', array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    $user->assignRole($role);

    return $user;
}

function userTile(array $stats, string $key): array
{
    return collect($stats['groups'])->pluck('tiles')->flatten(1)->firstWhere('key', $key);
}

it('leaves staff out of every user tile, the sign-ups series and recent sign-ups', function (): void {
    staffUser('moderator', ['phone_verified' => true, 'last_login_at' => now(), 'account_type' => AccountType::PRIVATE_INDIVIDUAL->value]);
    $viewer = staffUser();

    $stats = app(DashboardStatsService::class)->forUser($viewer, DashboardPeriod::WEEK);

    foreach (['users_total', 'users_new', 'users_business', 'users_private', 'users_active'] as $key) {
        expect(userTile($stats, $key)['value'])->toBe(0);
    }
    expect(userTile($stats, 'users_verified')['value'])->toBe(0)
        ->and(collect($stats['series']['users'])->sum('count'))->toBe(0)
        ->and($stats['recent']['signups'])->toBe([]);
});

it('still counts customers and splits business from individual', function (): void {
    staffUser();
    $business = User::factory()->create(['account_type' => AccountType::BUSINESS->value, 'phone_verified' => true, 'last_login_at' => now()->subDay()]);
    User::factory()->count(2)->create(['account_type' => AccountType::PRIVATE_INDIVIDUAL->value, 'phone_verified' => false]);

    $stats = app(DashboardStatsService::class)->forUser(staffUser('support'), DashboardPeriod::WEEK);

    expect(userTile($stats, 'users_total')['value'])->toBe(3)
        ->and(userTile($stats, 'users_business')['value'])->toBe(1)
        ->and(userTile($stats, 'users_private')['value'])->toBe(2)
        ->and(userTile($stats, 'users_verified')['value'])->toBe(33)
        ->and(userTile($stats, 'users_active')['value'])->toBe(1)
        ->and(collect($stats['series']['users'])->sum('count'))->toBe(3)
        ->and(collect($stats['recent']['signups'])->pluck('person.id')->all())->toContain($business->getKey());
});

it('opens a list that matches the card: audience=members leaves staff out', function (): void {
    staffUser('moderator', ['full_name' => 'Staff Person']);
    User::factory()->create(['full_name' => 'Plain Customer']);
    $viewer = staffUser();

    $stats = app(DashboardStatsService::class)->forUser($viewer, DashboardPeriod::WEEK);
    $href = userTile($stats, 'users_total')['href'];

    expect($href)->toContain('audience=members');

    actingAs($viewer)->get($href)->assertOk()
        ->assertSee('Plain Customer')->assertDontSee('Staff Person');

    actingAs($viewer)->get(route('admin.users.index'))->assertOk()
        ->assertSee('Plain Customer')->assertSee('Staff Person');
});

it('does not add queries for the staff filter', function (): void {
    $viewer = staffUser();
    User::factory()->create(); // a row in the recent list, so its avatar eager load is already counted
    $queries = function () use ($viewer): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(DashboardStatsService::class)->forUser($viewer, DashboardPeriod::WEEK);
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();
        Cache::flush();

        return $count;
    };

    $queries();
    $few = $queries();
    User::factory()->count(10)->create();
    staffUser('moderator');

    expect($queries())->toBe($few);
});
