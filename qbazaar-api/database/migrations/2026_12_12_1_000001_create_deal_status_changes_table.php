<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per status move of a purchase request, an offer or an order,
     * written by the models themselves so no transition can skip it.
     *
     *  - `actor_id` is NULL when the platform moved it (a sweep, or the ad
     *    leaving the market); otherwise it is the user who acted, which for
     *    staff is their own account.
     *  - The subject is polymorphic by name without a foreign key, so a
     *    deleted request or offer keeps its trail.
     */
    public function up(): void
    {
        Schema::create('deal_status_changes', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('subject_type', 20);
            $table->ulid('subject_id');
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->foreignUlid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['subject_type', 'subject_id', 'created_at'], 'deal_status_changes_subject_idx');
            $table->index(['actor_id', 'created_at'], 'deal_status_changes_actor_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deal_status_changes');
    }
};
