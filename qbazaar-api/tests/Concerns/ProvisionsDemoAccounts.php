<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Enums\DemoAccount;
use App\Models\User;
use App\Services\Demo\DemoAccountList;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Artisan;

/**
 * Sets the demo accounts up through the real command, so a test signs in
 * with the same random passwords the sign-in box would show.
 */
trait ProvisionsDemoAccounts
{
    protected function provisionDemoAccounts(string ...$options): string
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        return $this->runDemoAccountsCommand(...$options);
    }

    protected function runDemoAccountsCommand(string ...$options): string
    {
        Artisan::call('qbazaar:demo-accounts', array_fill_keys($options, true));

        return Artisan::output();
    }

    protected function demoUser(DemoAccount $account): User
    {
        return User::query()->where('email', $account->email())->firstOrFail();
    }

    protected function demoPassword(DemoAccount $account): string
    {
        return $this->demoPasswords()[$account->value];
    }

    /**
     * @return array<string, string> role key => password
     */
    protected function demoPasswords(): array
    {
        $passwords = [];

        foreach (app(DemoAccountList::class)->entries() as $entry) {
            $passwords[$entry['role']] = $entry['password'];
        }

        return $passwords;
    }
}
