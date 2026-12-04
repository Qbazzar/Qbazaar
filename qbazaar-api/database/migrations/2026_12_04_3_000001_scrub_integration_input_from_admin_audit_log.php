<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Admin request log entries written before AuditAdminMutations left out the
 * integration form kept what was submitted in it. This removes that part of
 * their input in one statement and keeps the rest of each entry; the per-key
 * 'settings' entries still say what changed. JSON_REMOVE behaves the same on
 * MariaDB, MySQL and SQLite, and leaves a document without the paths as is.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table((string) config('activitylog.table_name', 'activity_log'))
            ->where('log_name', 'admin')
            ->where('properties', 'like', '%"integrations%')
            ->update([
                'properties' => DB::raw('JSON_REMOVE(properties, \'$.input.integrations\', \'$.input.integrations_clear\')'),
            ]);
    }

    public function down(): void
    {
        // The removed values are gone on purpose.
    }
};
