<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Demo\DemoDataPurger;
use App\Services\Demo\DemoDataScope;
use App\Services\Demo\DemoPurgeAborted;
use App\Services\Demo\OrphanMediaSweeper;
use Illuminate\Console\Command;

class PurgeDemoDataCommand extends Command
{
    protected $signature = 'qbazaar:purge-demo-data
        {--dry-run : Print what would be deleted and change nothing}
        {--force : Allow running in production}
        {--confirm-database= : In production, the configured database name, typed back}
        {--with-orphan-files : Also delete media files whose database row no longer exists}
        {--only-orphan-files : Only delete orphaned media files, no rows}';

    protected $description = 'Delete all demo data (demo accounts, demo members and staff, load-test fixtures) with everything they own, and optionally the media files nobody points at. Real accounts are never touched.';

    public function handle(DemoDataPurger $purger, DemoDataScope $scope, OrphanMediaSweeper $sweeper): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $filesOnly = (bool) $this->option('only-orphan-files');
        $files = $filesOnly || $this->option('with-orphan-files');

        if (! $dryRun && ! $this->confirmRun()) {
            return self::FAILURE;
        }

        try {
            $scope->assertSafe();

            if (! $filesOnly) {
                $before = $purger->counts();
                $this->printSelection($scope, $before);
            }

            if ($dryRun) {
                return $this->finishDryRun($sweeper, $files);
            }

            return $this->purgeAndReport($purger, $sweeper, $before ?? [], $filesOnly, $files);
        } catch (DemoPurgeAborted $aborted) {
            $this->components->error($aborted->getMessage());

            return self::FAILURE;
        }
    }

    /** @param array<string, int> $before */
    private function purgeAndReport(DemoDataPurger $purger, OrphanMediaSweeper $sweeper, array $before, bool $filesOnly, bool $files): int
    {
        $failures = [];

        if (! $filesOnly) {
            $failures = $purger->purge(fn (string $line) => $this->components->twoColumnDetail($line, ''));
            $after = $purger->counts();
            $this->table(['Table', 'Before', 'After'], array_map(fn (string $table): array => [$table, $before[$table], $after[$table]], array_keys($before)));
        }

        if ($files) {
            $this->printFiles($sweeper, true);
        }

        foreach ($failures as $id => $message) {
            $this->components->error("User {$id} was not erased: {$message}");
        }

        if ($failures !== []) {
            $this->components->warn('Run the command again to finish what failed; it is safe to repeat.');

            return self::FAILURE;
        }

        $this->components->info('Done.');

        return self::SUCCESS;
    }

    private function finishDryRun(OrphanMediaSweeper $sweeper, bool $files): int
    {
        if ($files) {
            $this->printFiles($sweeper, false);
            $this->components->info('Files of media rows that still exist are not orphans yet: the real run counts them after the rows are gone.');
        }

        $this->components->info('Dry run: nothing was changed.');

        return self::SUCCESS;
    }

    /** @param array<string, int> $counts */
    private function printSelection(DemoDataScope $scope, array $counts): void
    {
        $this->table(['Demo users', 'Count'], array_map(fn (string $kind, int $count): array => [$kind, $count], array_keys($scope->userKinds()), $scope->userKinds()));
        $this->table(['Table', 'Rows to delete'], array_map(fn (string $table, int $count): array => [$table, $count], array_keys($counts), $counts));
    }

    private function printFiles(OrphanMediaSweeper $sweeper, bool $delete): void
    {
        $rows = [];

        foreach ($sweeper->disks() as $disk) {
            $totals = $delete ? $sweeper->sweep($disk) : $sweeper->measure($disk);
            $rows[] = [$disk, $totals['directories'], $totals['files'], $totals['bytes']];
        }

        $this->table(['Disk', 'Orphan media folders', 'Files', 'Bytes'], $rows);
    }

    /** Production needs --force and the database name typed as an option, since it runs without a terminal. */
    private function confirmRun(): bool
    {
        if ($this->laravel->isProduction()) {
            if (! $this->option('force')) {
                $this->components->error('Refusing to purge in production. Re-run with --force and --confirm-database=<name>.');

                return false;
            }

            $database = (string) config('database.connections.' . config('database.default') . '.database');

            if ($this->option('confirm-database') !== $database) {
                $this->components->error('--confirm-database does not match the configured database; nothing was changed.');

                return false;
            }

            return true;
        }

        if (! $this->option('force') && $this->input->isInteractive()) {
            return $this->confirm('This permanently deletes all demo data. Continue?');
        }

        return true;
    }
}
