<?php

declare(strict_types=1);

namespace App\Services\Demo;

use App\Enums\DemoAccount;
use App\Enums\PlatformSetting;
use App\Models\User;
use App\Services\Account\AccountEraser;
use App\Services\Settings\SettingsService;
use Illuminate\Support\Facades\DB;

/**
 * Removes the shared demo accounts that an earlier release created.
 * Nothing creates them any more.
 */
class DemoAccountProvisioner
{
    public function __construct(
        private readonly DemoAccountList $list,
        private readonly AccountEraser $eraser,
        private readonly SettingsService $settings,
    ) {}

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
}
