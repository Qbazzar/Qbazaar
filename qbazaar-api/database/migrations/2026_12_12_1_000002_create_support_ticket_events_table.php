<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Status and assignment history of a support ticket, same shape as `report_events`. */
    public function up(): void
    {
        Schema::create('support_ticket_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignUlid('support_ticket_id')->constrained('support_tickets')->cascadeOnDelete();
            $table->string('kind', 24);
            $table->string('from_value', 32)->nullable();
            $table->string('to_value', 32)->nullable();
            $table->foreignUlid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 1000)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['support_ticket_id', 'id'], 'support_ticket_events_ticket_idx');
            $table->index(['actor_id', 'created_at'], 'support_ticket_events_actor_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_ticket_events');
    }
};
