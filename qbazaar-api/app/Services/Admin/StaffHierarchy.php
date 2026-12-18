<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\StaffRole;
use App\Models\User;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Account-level actions (suspend, roles, password reset) are only allowed
 * downwards: never on yourself and never on a colleague of equal or higher
 * rank, so a compromised or rogue staff account cannot lock out or take over
 * the people above it, nor mint an account that outranks it.
 */
class StaffHierarchy
{
    public function canManage(User $actor, User $target): bool
    {
        if ($actor->is($target)) {
            return false;
        }

        // A shared demo staff login is public: it must not act on staff or on other demo accounts.
        if ($actor->is_demo && ($target->is_demo || $target->isStaff())) {
            return false;
        }

        return StaffRole::rankOf($target) < StaffRole::rankOf($actor);
    }

    public function ensureCanManage(User $actor, User $target): void
    {
        if (! $this->canManage($actor, $target)) {
            throw new AccessDeniedHttpException;
        }
    }

    /** A staff member may hand out roles up to their own rank, never above it. */
    public function canGrantRole(User $actor, string $role): bool
    {
        return (StaffRole::tryFrom($role)?->rank() ?? 0) <= StaffRole::rankOf($actor);
    }

    /** @param list<string> $roles */
    public function ensureCanGrantRoles(User $actor, array $roles): void
    {
        foreach ($roles as $role) {
            if (! $this->canGrantRole($actor, $role)) {
                throw new AccessDeniedHttpException;
            }
        }
    }
}
