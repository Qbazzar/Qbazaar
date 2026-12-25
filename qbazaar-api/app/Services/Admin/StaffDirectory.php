<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\UserStatus;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

/**
 * Finds staff by permission. The lookup starts from Spatie's pivot tables,
 * which hold only staff, so it never scans the users table: a whereHas on
 * users would test every customer row against the role subqueries.
 */
class StaffDirectory
{
    /**
     * @return Collection<int, User>
     */
    public function activeWithPermission(string $permission, ?string $exceptUserId = null): Collection
    {
        $ids = array_values(array_diff($this->idsWithPermission($permission), [$exceptUserId]));

        return $ids === [] ? new Collection : $this->activeAmong($ids)->get();
    }

    /**
     * @param Closure(Collection<int, User>): void $callback
     */
    public function chunkActiveWithPermission(string $permission, int $chunkSize, Closure $callback): void
    {
        $ids = $this->idsWithPermission($permission);

        if ($ids !== []) {
            $this->activeAmong($ids)->chunkById($chunkSize, $callback);
        }
    }

    /**
     * Includes staff who are not active, such as suspended accounts.
     *
     * @return Collection<int, User>
     */
    public function withPermissionInAnyStatus(string $permission): Collection
    {
        $ids = $this->idsWithPermission($permission);

        return $ids === [] ? new Collection : User::query()->whereIn('id', $ids)->get();
    }

    /**
     * Users holding the permission through a role or directly.
     *
     * @return list<string>
     */
    public function idsWithPermission(string $permission): array
    {
        $permissionIds = Permission::query()->where('name', $permission)->pluck('id')->all();

        if ($permissionIds === []) {
            return [];
        }

        /** @var array<string, string> $tables */
        $tables = config('permission.table_names');
        $morphKey = (string) config('permission.column_names.model_morph_key', 'model_id');
        $rolePivotKey = (string) (config('permission.column_names.role_pivot_key') ?? 'role_id');
        $permissionPivotKey = (string) (config('permission.column_names.permission_pivot_key') ?? 'permission_id');
        $userMorphClass = (new User)->getMorphClass();

        $roleIds = DB::table($tables['role_has_permissions'])
            ->whereIn($permissionPivotKey, $permissionIds)
            ->pluck($rolePivotKey)
            ->all();

        $viaRoles = $roleIds === [] ? [] : DB::table($tables['model_has_roles'])
            ->where('model_type', $userMorphClass)
            ->whereIn($rolePivotKey, $roleIds)
            ->pluck($morphKey)
            ->all();

        $direct = DB::table($tables['model_has_permissions'])
            ->where('model_type', $userMorphClass)
            ->whereIn($permissionPivotKey, $permissionIds)
            ->pluck($morphKey)
            ->all();

        return array_values(array_unique(array_map('strval', [...$viaRoles, ...$direct])));
    }

    /**
     * @param list<string> $ids
     *
     * @return Builder<User>
     */
    private function activeAmong(array $ids): Builder
    {
        return User::query()->whereIn('id', $ids)->where('status', UserStatus::ACTIVE->value);
    }
}
