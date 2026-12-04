<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Admin request log entries written before AuditAdminMutations left out the
 * integration form kept what was submitted in it. This removes that part of
 * their input and keeps the rest of each entry; the per-key 'settings'
 * entries still say what changed. Only settings saves match, a handful of
 * rows, so each is rewritten on its own.
 */
return new class extends Migration
{
    private const REDACTED_INPUT = ['integrations', 'integrations_clear'];

    public function up(): void
    {
        $table = (string) config('activitylog.table_name', 'activity_log');

        DB::table($table)
            ->where('log_name', 'admin')
            ->where('properties', 'like', '%"integrations%')
            ->select(['id', 'properties'])
            ->chunkById(100, function (Collection $entries) use ($table): void {
                foreach ($entries as $entry) {
                    $properties = json_decode((string) $entry->properties, true);

                    if (! is_array($properties) || ! is_array($properties['input'] ?? null)) {
                        continue;
                    }

                    $properties['input'] = array_diff_key($properties['input'], array_flip(self::REDACTED_INPUT));

                    DB::table($table)->where('id', $entry->id)->update([
                        'properties' => json_encode($properties, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    ]);
                }
            });
    }

    public function down(): void
    {
        // The removed values are gone on purpose.
    }
};
