<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Platform-wide broadcasts belong to moderators and super admins. The seeder
 * no longer gives the permission to support, and production deploys do not run
 * the seeders, so the live role is trimmed here. Safe to run twice, and a no-op
 * when the role or the permission is missing.
 */
return new class extends Migration
{
    private const string ROLE = 'support';

    private const string PERMISSION = 'notifications.broadcast';

    private const string GUARD = 'web';

    public function up(): void
    {
        [$role, $permission] = $this->find();

        if ($role !== null && $permission !== null) {
            $role->revokePermissionTo($permission);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        [$role, $permission] = $this->find();

        if ($role !== null && $permission !== null) {
            $role->givePermissionTo($permission);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * @return array{0: Role|null, 1: Permission|null}
     */
    private function find(): array
    {
        return [
            Role::query()->where('name', self::ROLE)->where('guard_name', self::GUARD)->first(),
            Permission::query()->where('name', self::PERMISSION)->where('guard_name', self::GUARD)->first(),
        ];
    }
};
