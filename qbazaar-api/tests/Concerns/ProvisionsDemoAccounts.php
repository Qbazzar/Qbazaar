<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Enums\DemoAccount;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

/**
 * Builds flagged demo users directly, so the protection rules can still be
 * tested for any `is_demo` account that exists. Nothing in the app creates them.
 */
trait ProvisionsDemoAccounts
{
    protected function provisionDemoAccounts(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        foreach (DemoAccount::cases() as $account) {
            $user = User::factory()->create([
                'full_name' => $account->fullName(),
                'email' => $account->email(),
                'phone' => $account->phone(),
                'account_type' => $account->accountType(),
                'password' => $this->demoPassword($account),
            ]);
            $user->forceFill(['is_demo' => true, 'business_verified_at' => $account->accountType()->value === 'business' ? now() : null])->save();

            if ($account->staffRole() !== null) {
                $user->assignRole($account->staffRole()->value);
            }
        }
    }

    protected function demoUser(DemoAccount $account): User
    {
        return User::query()->where('email', $account->email())->firstOrFail();
    }

    protected function demoPassword(DemoAccount $account): string
    {
        return 'Demo-test-' . $account->value . '-9x';
    }
}
