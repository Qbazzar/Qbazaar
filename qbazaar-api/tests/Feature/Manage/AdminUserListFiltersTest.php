<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withoutVite();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('super_admin');
});

function listedUserIds(array $query): array
{
    return actingAs(test()->admin)->get(route('admin.users.index', $query))
        ->assertOk()->viewData('users')->pluck('id')->all();
}

it('filters users by account type and ignores unknown values', function (): void {
    $business = User::factory()->create(['account_type' => 'business']);
    $private = User::factory()->create(['account_type' => 'private']);

    $ids = listedUserIds(['account_type' => 'business']);
    expect($ids)->toContain($business->id)->not->toContain($private->id);

    expect(listedUserIds(['account_type' => 'bogus']))->toContain($business->id, $private->id);
});

it('filters users by verified phone', function (): void {
    $verified = User::factory()->create(['phone_verified' => true]);
    $unverified = User::factory()->create(['phone_verified' => false]);

    $ids = listedUserIds(['phone_verified' => '1']);
    expect($ids)->toContain($verified->id)->not->toContain($unverified->id);
});

it('filters users active within seven days', function (): void {
    $recent = User::factory()->create(['last_login_at' => now()->subDays(2)]);
    $stale = User::factory()->create(['last_login_at' => now()->subDays(30)]);
    $never = User::factory()->create(['last_login_at' => null]);

    $ids = listedUserIds(['active' => '7']);
    expect($ids)->toContain($recent->id)->not->toContain($stale->id)->not->toContain($never->id);

    expect(listedUserIds(['active' => '9999']))->toContain($stale->id);
});
