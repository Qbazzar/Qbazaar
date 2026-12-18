<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Demo\DemoAccountConflict;
use App\Services\Demo\DemoAccountProvisioner;
use Illuminate\Console\Command;

/**
 * Sets up the six shared accounts a client uses to try the site. Their
 * passwords are random, kept hashed on the user and, for the sign-in box,
 * encrypted in the integration settings; they are never printed or logged.
 */
class DemoAccountsCommand extends Command
{
    protected $signature = 'qbazaar:demo-accounts
        {--rotate : Give every demo account a new password}
        {--remove : Delete the demo accounts and empty the sign-in box list}';

    protected $description = 'Create or refresh the shared demo accounts (2 buyers, 2 sellers, a moderator and a support agent) and the list the sign-in box shows. Safe to re-run. Switch the box on from /admin/settings.';

    public function handle(DemoAccountProvisioner $provisioner): int
    {
        if ($this->option('remove') && $this->option('rotate')) {
            $this->components->error('Use --remove or --rotate, not both.');

            return self::INVALID;
        }

        if ($this->option('remove')) {
            $this->components->info("Removed {$provisioner->remove()} demo account(s) and emptied the list.");

            return self::SUCCESS;
        }

        try {
            $report = $provisioner->provision((bool) $this->option('rotate'));
        } catch (DemoAccountConflict $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->table(['Sign-in'], array_map(fn (string $identifier): array => [$identifier], $report->identifiers));
        $this->components->info("Created {$report->created}, updated {$report->updated}, new passwords for {$report->passwordsSet}. Passwords are not printed: they are in the sign-in box once it is switched on.");

        return self::SUCCESS;
    }
}
