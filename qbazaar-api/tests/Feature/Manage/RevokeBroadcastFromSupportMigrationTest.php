<?php

declare(strict_types=1);

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

function revokeBroadcastMigration(): object
{
    return require database_path('migrations/2026_12_21_1_000001_revoke_broadcast_from_support_role.php');
}

function roleHolds(string $role, string $permission): bool
{
    return Role::findByName($role, 'web')->fresh()->hasPermissionTo($permission);
}

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    Role::findByName('support', 'web')->givePermissionTo('notifications.broadcast');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

it('takes the broadcast permission away from support and keeps it for the others', function (): void {
    expect(roleHolds('support', 'notifications.broadcast'))->toBeTrue();

    revokeBroadcastMigration()->up();
    revokeBroadcastMigration()->up();

    expect(roleHolds('support', 'notifications.broadcast'))->toBeFalse()
        ->and(roleHolds('super_admin', 'notifications.broadcast'))->toBeTrue()
        ->and(roleHolds('moderator', 'notifications.broadcast'))->toBeTrue()
        ->and(roleHolds('support', 'inbox.reply'))->toBeTrue();
});

it('gives the permission back on rollback', function (): void {
    revokeBroadcastMigration()->up();
    revokeBroadcastMigration()->down();

    expect(roleHolds('support', 'notifications.broadcast'))->toBeTrue();
});

it('does nothing when the support role is missing', function (): void {
    Role::findByName('support', 'web')->delete();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    revokeBroadcastMigration()->up();
    revokeBroadcastMigration()->down();

    expect(Role::query()->where('name', 'support')->exists())->toBeFalse()
        ->and(roleHolds('super_admin', 'notifications.broadcast'))->toBeTrue();
});
