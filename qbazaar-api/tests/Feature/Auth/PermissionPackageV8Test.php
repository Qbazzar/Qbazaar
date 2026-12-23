<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

enum PermissionProbeRole: string
{
    case Editor = 'probe_editor';
}

beforeEach(function (): void {
    Route::middleware(['web', 'auth', 'role:probe_editor'])->get('/_probe/role', fn () => response()->json(['ok' => true]));
    Route::middleware(['web', 'auth', 'permission:probe.write'])->get('/_probe/permission', fn () => response()->json(['ok' => true]));
});

it('finds and creates roles and permissions by backed enum', function (): void {
    $role = Role::findOrCreate(PermissionProbeRole::Editor, 'web');

    expect(Role::findByName(PermissionProbeRole::Editor, 'web')->is($role))->toBeTrue();
});

it('gates a route by role', function (): void {
    Role::findOrCreate('probe_editor', 'web');
    $user = User::factory()->create();

    actingAs($user);
    getJson('/_probe/role')->assertForbidden();

    $user->assignRole('probe_editor');
    getJson('/_probe/role')->assertOk();
});

it('gates a route by permission and sees a grant after the cache is reset', function (): void {
    Permission::findOrCreate('probe.write', 'web');
    $user = User::factory()->create();

    actingAs($user);
    getJson('/_probe/permission')->assertForbidden();

    $user->givePermissionTo('probe.write');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $user->unsetRelation('permissions');

    getJson('/_probe/permission')->assertOk();
});
