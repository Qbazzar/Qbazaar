<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * `reference` is the short code the reporter quotes (R-XXXXXXXX, the tail
     * of the ULID). `assigned_to` and `escalated_to_role` / `escalated_at` are
     * the working state of the staff queue; every change is also written to
     * `report_events`, the history shown on the report page.
     */
    public function up(): void
    {
        Schema::table('reports', function (Blueprint $table): void {
            $table->string('reference', 16)->nullable()->after('id');
            $table->foreignUlid('assigned_to')->nullable()->after('reviewed_at')->constrained('users')->nullOnDelete();
            $table->string('escalated_to_role', 32)->nullable()->after('assigned_to');
            $table->timestamp('escalated_at')->nullable()->after('escalated_to_role');

            $table->unique('reference', 'reports_reference_unique');
            $table->index(['assigned_to', 'status'], 'reports_assigned_status_idx');
            $table->index(['escalated_to_role', 'status'], 'reports_escalated_status_idx');
        });

        $this->backfillReferences();

        Schema::create('report_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignUlid('report_id')->constrained('reports')->cascadeOnDelete();
            $table->string('kind', 24);
            $table->string('from_value', 32)->nullable();
            $table->string('to_value', 32)->nullable();
            $table->foreignUlid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 1000)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['report_id', 'id'], 'report_events_report_idx');
            $table->index(['actor_id', 'created_at'], 'report_events_actor_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_events');

        Schema::table('reports', function (Blueprint $table): void {
            $table->dropForeign(['assigned_to']);
            $table->dropIndex('reports_assigned_status_idx');
            $table->dropIndex('reports_escalated_status_idx');
            $table->dropUnique('reports_reference_unique');
            $table->dropColumn(['assigned_to', 'reference', 'escalated_to_role', 'escalated_at']);
        });
    }

    private function backfillReferences(): void
    {
        DB::table('reports')->whereNull('reference')->orderBy('id')->chunkById(500, function ($rows): void {
            foreach ($rows as $row) {
                DB::table('reports')->where('id', $row->id)->update(['reference' => 'R-' . strtoupper(substr((string) $row->id, -8))]);
            }
        });
    }
};
