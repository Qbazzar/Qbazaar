<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Production deploys do not run the seeders, so the mailbox permissions are
 * created here. Support answers customers, so it can read and reply; moderators
 * get nothing, because they must not read customer mail. Existing roles are only added to, never trimmed, so edits made
 * in the permission matrix survive.
 */
return new class extends Migration
{
    /** @var array<string, list<string>> */
    private const array GRANTS = [
        'super_admin' => ['inbox.view', 'inbox.reply'],
        'support' => ['inbox.view', 'inbox.reply'],
    ];

    public function up(): void
    {
        foreach (['inbox.view', 'inbox.reply'] as $name) {
            Permission::findOrCreate($name, 'web');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::GRANTS as $roleName => $permissions) {
            Role::query()->where('name', $roleName)->where('guard_name', 'web')->get()
                ->each(fn (Role $role) => $role->givePermissionTo($permissions));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::query()->whereIn('name', ['inbox.view', 'inbox.reply'])->where('guard_name', 'web')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
