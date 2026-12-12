<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An admin can cancel a promotion with a written reason; an active one
     * is refunded to the seller's wallet: `refunded_at` records when,
     * `refunded_amount` how much and `refund_mode` whether it was pro rata
     * or in full.
     */
    public function up(): void
    {
        Schema::table('ad_promotions', function (Blueprint $table): void {
            $table->foreignUlid('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancellation_reason', 500)->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->decimal('refunded_amount', 14, 2)->nullable();
            $table->string('refund_mode', 10)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ad_promotions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropColumn(['cancellation_reason', 'cancelled_at', 'refunded_at', 'refunded_amount', 'refund_mode']);
        });
    }
};
