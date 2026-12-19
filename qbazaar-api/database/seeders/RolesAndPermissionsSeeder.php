<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\AccountType;
use App\Enums\Language;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Seeds the staff RBAC layer enforced on every /admin route.
 *
 * Two-step bootstrap:
 *   1. Permissions + Roles get created idempotently. We use firstOrCreate so
 *      re-running the seeder in dev does not duplicate rows or trip on the
 *      (name, guard_name) unique key. Only a role created by this run gets
 *      the default permissions below: an existing role keeps the
 *      permissions a super admin set in the permission matrix (AD-17.15).
 *      Re-running it on a live install (the deploy checklist does when a
 *      release adds permissions) creates the missing permissions and gives
 *      them to super_admin only; a permission meant for an existing role
 *      reaches it through its own migration (see
 *      2026_10_18_2_000005_grant_company_and_home_section_permissions).
 *   2. The first matching admin user is granted `super_admin`. If no admin
 *      user exists yet we create the canonical admin account so a fresh
 *      `migrate:fresh --seed` produces a working /admin login out of the box.
 *
 * Why permissions live here (and not in a dedicated config file)?
 *   - Spatie Permission expects rows in DB; centralising the canonical list
 *     in one seeder means we have one source of truth and one place to
 *     extend when a new admin feature ships.
 *
 * The admin guard is `web` because the admin panel authenticates against the
 * same session/cookie stack as a regular Laravel web app. Sanctum tokens are for
 * the public mobile/web API only.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Canonical permission catalogue. Grouped only for readability; the
     * underlying string IDs are what Spatie persists.
     *
     * @var list<string>
     */
    private const array PERMISSIONS = [
        // Users
        'users.view',
        'users.update',
        'users.ban',
        'users.delete',
        'users.impersonate',
        'roles.manage',

        // Ads
        'ads.view',
        'ads.update',
        'ads.delete',
        'ads.approve',
        'ads.reject',
        'ads.suspend',
        'ads.feature',
        'offers.view',
        // Cancel an open offer from the panel
        'offers.manage',

        // Taxonomy
        'categories.manage',
        'locations.manage',

        // Reports / moderation queue
        'reports.view',
        'reports.action',

        // Support desk and private conversations
        'support.view',
        'support.reply',
        'conversations.view',

        // Support mailbox hosted on Resend: read it, and answer from it
        'inbox.view',
        'inbox.reply',

        // Audit trail
        'activity.view',

        // Broadcast notifications
        'notifications.broadcast',

        // Moderation rule DB editor
        'moderation-rules.manage',

        // CMS (Sprint 12 pre-wire so admins are ready when those resources land)
        'pages.manage',
        'articles.manage',

        // Platform settings (commission policy, ad lifecycle)
        'settings.manage',

        // Third-party credentials (email, SMS, Google, Apple, push, anti-bot, payment): super_admin only
        'integrations.manage',

        // Ledger, wallets and orders (read-only; also receives reconciliation alerts)
        'finance.view',

        // Approve settlements, withdrawals and promotion bank transfers, rule on order disputes (super_admin only by default)
        'finance.manage',

        // Companies: the directory and application queue (view), the verified badge and
        // application decisions (verify), the featured list (feature), home rails (manage)
        'companies.view',
        'companies.verify',
        'companies.feature',
        'home-sections.manage',
    ];

    /**
     * Moderator role — read everything + ad lifecycle moderation + the safe
     * subset of user actions (ban / unban). Cannot delete users, cannot
     * impersonate, cannot touch CMS.
     *
     * @var list<string>
     */
    private const array MODERATOR_PERMISSIONS = [
        'users.view',
        'users.ban',
        'ads.view',
        'ads.update',
        'ads.approve',
        'ads.reject',
        'ads.suspend',
        'ads.feature',
        'offers.view',
        'offers.manage',
        'categories.manage',
        'locations.manage',
        'reports.view',
        'reports.action',
        'support.view',
        'support.reply',
        'conversations.view',
        'inbox.view',
        'notifications.broadcast',
        'moderation-rules.manage',
        'companies.view',
        'companies.verify',
        'companies.feature',
        'home-sections.manage',
    ];

    /**
     * Support role — read-only plus the support desk and broadcasts.
     * Designed for first-line customer support; cannot moderate ads or ban.
     *
     * @var list<string>
     */
    private const array SUPPORT_PERMISSIONS = [
        'users.view',
        'ads.view',
        'reports.view',
        'support.view',
        'support.reply',
        'inbox.view',
        'inbox.reply',
        'notifications.broadcast',
        'companies.view',
    ];

    public function run(): void
    {
        // Spatie caches the resolved permission table aggressively. Clearing
        // first guarantees a re-seed in CI sees the latest entries.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $name) {
            Permission::findOrCreate($name, 'web');
        }

        // Permissions were just inserted; Spatie's in-memory cache still holds
        // the pre-insert snapshot, so syncPermissions() below would 404. A
        // second forget flushes the now-stale cache before the role sync.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // super_admin always holds everything and the permission matrix never edits it.
        Role::findOrCreate('super_admin', 'web')->syncPermissions(self::PERMISSIONS);

        $this->seedDefaultsOnce('moderator', self::MODERATOR_PERMISSIONS);
        $this->seedDefaultsOnce('support', self::SUPPORT_PERMISSIONS);

        $this->ensureSuperAdminUser();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * A role gets its default permissions only when this run creates it. On
     * an existing install the role keeps what a super admin set in the
     * permission matrix, so re-running the seeder never undoes those edits.
     *
     * @param list<string> $permissions
     */
    private function seedDefaultsOnce(string $name, array $permissions): void
    {
        /** @var Role $role */
        $role = Role::findOrCreate($name, 'web');

        if ($role->wasRecentlyCreated) {
            $role->syncPermissions($permissions);
        }
    }

    /**
     * Pick or provision the canonical admin user, then attach super_admin.
     *
     * We look up by the well-known seeded email first so re-seeds remain
     * idempotent. If the row is missing (fresh install), we create it with
     * a deterministic dev password and flag it, so the admin panel only
     * opens the profile page until that password is replaced.
     */
    private function ensureSuperAdminUser(): void
    {
        $email = 'admin@qbazaar.qa';

        /** @var User $admin */
        $admin = User::query()->firstOrCreate(
            ['email' => $email],
            [
                'full_name' => 'QBazaar Admin',
                'phone' => '+97455000000',
                'password' => Hash::make('password'),
                'account_type' => AccountType::PRIVATE_INDIVIDUAL->value,
                'status' => UserStatus::ACTIVE->value,
                'language' => Language::ARABIC->value,
                'email_verified' => true,
                'phone_verified' => true,
            ],
        );

        if ($admin->wasRecentlyCreated) {
            $admin->forceFill(['must_change_password' => true])->save();
        }

        if (! $admin->hasRole('super_admin')) {
            $admin->assignRole('super_admin');
        }
    }
}
