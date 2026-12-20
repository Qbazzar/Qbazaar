<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pulse only trims its tables while it ingests, so with Pulse switched off
 * the rows it already wrote would stay (and be dumped nightly) for ever.
 * Deletes in small id-ordered batches to keep each statement short.
 */
class PrunePulseCommand extends Command
{
    /** @var array<string, string> table => its time column */
    private const array TABLES = ['pulse_entries' => 'timestamp', 'pulse_aggregates' => 'bucket'];

    protected $signature = 'pulse:prune-old';

    protected $description = 'Delete Pulse rows older than the retention window, in batches';

    public function handle(): int
    {
        $cutoff = now()->subDays(max(1, (int) config('qbazaar.retention.pulse_days')))->getTimestamp();
        $deleted = 0;

        foreach (self::TABLES as $table => $column) {
            if (Schema::hasTable($table)) {
                $deleted += $this->pruneTable($table, $column, $cutoff);
            }
        }

        $this->info("Deleted {$deleted} Pulse rows.");

        return self::SUCCESS;
    }

    private function pruneTable(string $table, string $column, int $cutoff): int
    {
        $batch = max(1, (int) config('qbazaar.retention.prune_chunk'));
        $total = 0;

        do {
            $ids = DB::table($table)->where($column, '<', $cutoff)->limit($batch)->pluck('id');
            $total += $ids->isEmpty() ? 0 : DB::table($table)->whereIn('id', $ids->all())->delete();
        } while ($ids->count() === $batch);

        return $total;
    }
}
