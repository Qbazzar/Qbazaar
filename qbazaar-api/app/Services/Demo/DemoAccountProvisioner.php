<?php

declare(strict_types=1);

namespace App\Services\Demo;

use App\Actions\Social\UpdateBusinessProfileAction;
use App\Enums\DemoAccount;
use App\Enums\Language;
use App\Enums\PlatformSetting;
use App\Enums\StaffRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Services\Account\AccountEraser;
use App\Services\Settings\SettingsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * Creates, refreshes and removes the shared demo accounts, and keeps the
 * list the sign-in box shows in step with them. Safe to run again: an
 * account keeps its password unless a rotation is asked for.
 *
 * @phpstan-import-type Entry from DemoAccountList
 */
class DemoAccountProvisioner
{
    private const int PASSWORD_LENGTH = 16;

    public function __construct(
        private readonly DemoAccountList $list,
        private readonly UpdateBusinessProfileAction $businessProfiles,
        private readonly AccountEraser $eraser,
        private readonly SettingsService $settings,
    ) {}

    /**
     * @throws DemoAccountConflict when a real account holds a demo email or phone, or a staff role is missing
     */
    public function provision(bool $rotate): DemoProvisionReport
    {
        $this->ensureStaffRolesExist();
        $known = $this->knownPasswords();

        return DB::transaction(function () use ($rotate, $known): DemoProvisionReport {
            $results = array_map(
                fn (DemoAccount $account): array => $this->sync($account, $known[$account->value] ?? null, $rotate),
                DemoAccount::cases(),
            );
            $entries = array_column($results, 'entry');

            $this->list->replace($entries);

            return new DemoProvisionReport(
                created: count(array_filter(array_column($results, 'created'))),
                updated: count(array_filter(array_column($results, 'created'), fn (bool $created): bool => ! $created)),
                passwordsSet: count(array_filter(array_column($results, 'passwordChanged'))),
                identifiers: array_column($entries, 'identifier'),
            );
        });
    }

    /**
     * @return array{entry: Entry, created: bool, passwordChanged: bool}
     */
    private function sync(DemoAccount $account, ?string $known, bool $rotate): array
    {
        $user = $this->findOrNew($account);
        $created = ! $user->exists;
        $password = $this->passwordFor($user, $known, $rotate);

        $this->save($user, $account, $password['plain'], $password['changed']);

        return [
            'entry' => $this->entry($account, $password['plain']),
            'created' => $created,
            'passwordChanged' => $password['changed'],
        ];
    }

    /**
     * Erases the demo accounts and everything they own, empties the list and
     * switches the box off, all or nothing.
     */
    public function remove(): int
    {
        return DB::transaction(function (): int {
            $users = User::withTrashed()
                ->with('media')
                ->where('is_demo', true)
                ->whereIn('email', array_map(fn (DemoAccount $account): string => $account->email(), DemoAccount::cases()))
                ->get();

            foreach ($users as $user) {
                $this->eraser->erase($user);
            }

            $this->list->clear();
            $this->settings->put(PlatformSetting::DEMO_ACCOUNTS_VISIBLE, 0, null);

            return $users->count();
        });
    }

    private function findOrNew(DemoAccount $account): User
    {
        $user = User::withTrashed()->where('email', $account->email())->first();

        if ($user !== null && ! $user->is_demo) {
            throw new DemoAccountConflict("A real account already uses {$account->email()}.");
        }

        $phoneTaken = User::withTrashed()
            ->where('phone', $account->phone())
            ->when($user !== null, fn ($query) => $query->whereKeyNot($user?->id))
            ->exists();

        if ($phoneTaken) {
            throw new DemoAccountConflict("Another account already uses the phone of {$account->email()}.");
        }

        return $user ?? new User;
    }

    /**
     * @return array{plain: string, changed: bool}
     */
    private function passwordFor(User $user, ?string $known, bool $rotate): array
    {
        if (! $rotate && $known !== null && $user->exists && $user->passwordMatches($known)) {
            return ['plain' => $known, 'changed' => false];
        }

        return ['plain' => Str::password(self::PASSWORD_LENGTH, symbols: false), 'changed' => true];
    }

    private function save(User $user, DemoAccount $account, string $password, bool $passwordChanged): void
    {
        if ($user->trashed()) {
            $user->restore();
        }

        $user->forceFill([
            'full_name' => $account->fullName(),
            'email' => $account->email(),
            'phone' => $account->phone(),
            'account_type' => $account->accountType(),
            'language' => $account->isStaff() ? Language::ENGLISH : Language::ARABIC,
            'status' => UserStatus::ACTIVE,
            'email_verified' => true,
            'phone_verified' => true,
            'must_change_password' => false,
            'deletion_requested_at' => null,
            'is_demo' => true,
        ]);

        if ($passwordChanged) {
            $user->password = $password;
        }

        $user->save();
        $user->syncRoles($account->staffRole() === null ? [] : [$account->staffRole()->value]);

        if ($user->isBusiness()) {
            $this->dressBusiness($user, $account);
        }
    }

    private function dressBusiness(User $user, DemoAccount $account): void
    {
        ($this->businessProfiles)($user, $account->businessProfile());

        if ($user->business_verified_at === null) {
            $user->forceFill(['business_verified_at' => now()])->save();
        }
    }

    /**
     * @return Entry
     */
    private function entry(DemoAccount $account, string $password): array
    {
        return [
            'role' => $account->value,
            'identifier' => $account->email(),
            'password' => $password,
            'sign_in' => $account->isStaff() ? 'admin' : 'site',
            'admin_url' => null,
        ];
    }

    /**
     * @return array<string, string> role key => the password the list holds now
     */
    private function knownPasswords(): array
    {
        $known = [];

        foreach ($this->list->entries() as $entry) {
            $known[$entry['role']] = $entry['password'];
        }

        return $known;
    }

    private function ensureStaffRolesExist(): void
    {
        foreach ([StaffRole::MODERATOR, StaffRole::SUPPORT] as $role) {
            if (! Role::query()->where('name', $role->value)->where('guard_name', 'web')->exists()) {
                throw new DemoAccountConflict("The {$role->value} role does not exist yet: run the roles and permissions seeder first.");
            }
        }
    }
}
