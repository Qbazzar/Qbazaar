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
        {--force : Required for a real run}
        {--confirm-database= : Required for a real run: the configured database name, typed back}
        {--with-orphan-files : Also delete media files whose database row no longer exists}
        {--only-orphan-files : Only delete orphaned media files, no rows}
        {--keep= : Comma-separated e-mails of real (is_demo = 0) users on a demo address to leave alone}
        {--confirm-bucket= : With orphan files on a real run: comma-separated buckets of every s3 disk that is swept}';

    protected $description = 'Delete all demo data (demo accounts, demo members and staff, load-test fixtures) with everything they own, and optionally the media files nobody points at. Real accounts are never touched.';

    public function handle(OrphanMediaSweeper $sweeper): int
    {
        // One shared scope, so the purger and the ledger purger see the same --keep list.
        $this->laravel->singleton(DemoDataScope::class);
        $scope = $this->laravel->make(DemoDataScope::class);
        $scope->keep(explode(',', (string) $this->option('keep')));
        $purger = $this->laravel->make(DemoDataPurger::class);

        $dryRun = (bool) $this->option('dry-run');
        $filesOnly = (bool) $this->option('only-orphan-files');
        $files = $filesOnly || $this->option('with-orphan-files');

        if (! $dryRun && ! $this->confirmRun()) {
            return self::FAILURE;
        }

        try {
            if ($files && ! $dryRun) {
                $this->assertBucketsConfirmed($sweeper);
            }

            if (! $filesOnly) {
                $purger->preflight();
                $before = $purger->counts();
                $this->printSelection($scope, $purger, $before);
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
        $leftovers = 0;

        if (! $filesOnly) {
            $failures = $purger->purge(fn (string $line) => $this->components->twoColumnDetail($line, ''));
            $after = $purger->counts();
            $this->table(['Table', 'Before', 'After'], array_map(fn (string $table): array => [$table, $before[$table], $after[$table]], array_keys($before)));
        }

        if ($files) {
            $leftovers = $this->printFiles($sweeper, true);
        }

        foreach ($failures as $id => $message) {
            $this->components->error("User {$id} was not erased: {$message}");
        }

        if ($leftovers > 0) {
            $this->components->warn("{$leftovers} orphan media folder(s) could not be removed; run the command again.");
        }

        if ($failures !== []) {
            $this->components->warn('Run the command again to finish what failed; it is safe to repeat.');
        }

        if ($failures !== [] || $leftovers > 0) {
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
    private function printSelection(DemoDataScope $scope, DemoDataPurger $purger, array $counts): void
    {
        $kinds = $scope->userKinds();
        $kept = $scope->assertKeepable();

        if ($kept !== []) {
            $this->table(['Kept by --keep'], array_map(fn (string $email): array => [$email], $kept));
        }

        $this->table(['Demo users', 'Count'], array_map(fn (string $kind, int $count): array => [$kind, $count], array_keys($kinds), $kinds));
        $this->table(['Table', 'Rows to delete'], array_map(fn (string $table, int $count): array => [$table, $count], array_keys($counts), $counts));

        $shared = $purger->sharedWithRealUsers();

        $this->components->warn('Selected rows that also involve a real (non-demo) user and go with the demo side:');
        $this->table(['Table', 'Rows'], array_map(fn (string $table, int $count): array => [$table, $count], array_keys($shared), $shared));
    }

    /** @return int orphan folders still there after a real sweep */
    private function printFiles(OrphanMediaSweeper $sweeper, bool $delete): int
    {
        $rows = [];
        $remaining = 0;

        foreach ($sweeper->disks() as $disk) {
            ['driver' => $driver, 'bucket' => $bucket] = $sweeper->describe($disk);
            $totals = $delete ? $sweeper->sweep($disk) : $sweeper->report($disk);
            $remaining += $totals['remaining'] ?? 0;
            $rows[] = [$disk, $driver, $bucket ?? '-', $totals['directories'], $totals['files'], $totals['bytes'], $totals['remaining'] ?? '-'];
        }

        $this->table(['Disk', 'Driver', 'Bucket', 'Orphan folders', 'Files', 'Bytes', 'Remaining'], $rows);

        return $remaining;
    }

    /**
     * A bucket can be shared with another environment, so every s3 disk the
     * sweep would touch has to be named by the operator.
     *
     * @throws DemoPurgeAborted
     */
    private function assertBucketsConfirmed(OrphanMediaSweeper $sweeper): void
    {
        $confirmed = array_filter(array_map('trim', explode(',', (string) $this->option('confirm-bucket'))));

        foreach ($sweeper->disks() as $disk) {
            ['driver' => $driver, 'bucket' => $bucket] = $sweeper->describe($disk);

            if ($driver === 's3' && ($bucket === null || ! in_array($bucket, $confirmed, true))) {
                throw new DemoPurgeAborted("Disk [{$disk}] is s3 and its bucket is not listed in --confirm-bucket; nothing was deleted. Run with --dry-run to see the names.");
            }
        }
    }

    /** A real run needs --force and the database name typed back, in every environment. */
    private function confirmRun(): bool
    {
        if (! $this->option('force')) {
            $this->components->error('Refusing to purge without --force and --confirm-database=<name>. Use --dry-run to look first.');

            return false;
        }

        $database = (string) config('database.connections.' . config('database.default') . '.database');

        if ($database === '' || $this->option('confirm-database') !== $database) {
            $this->components->error('--confirm-database does not match the configured database; nothing was changed.');

            return false;
        }

        return true;
    }
}
