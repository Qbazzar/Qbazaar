<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Who accepted a request or offer, who completed an order, and when the
     * buyer said they received the item. `expired_at` lets a purchase
     * request that the seller never answered close like an offer does.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->foreignUlid('completed_by')->nullable()->after('cancelled_by')->constrained('users')->nullOnDelete();
            $table->timestamp('buyer_received_at')->nullable()->after('handed_over_at');
            $table->index(['status', 'created_at'], 'orders_status_created_idx');
        });

        Schema::table('offers', function (Blueprint $table): void {
            $table->foreignUlid('accepted_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::table('purchase_requests', function (Blueprint $table): void {
            $table->foreignUlid('accepted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expired_at')->nullable();
            $table->index(['status', 'created_at'], 'purchase_requests_status_created_idx');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_requests', function (Blueprint $table): void {
            $table->dropIndex('purchase_requests_status_created_idx');
            $table->dropConstrainedForeignId('accepted_by');
            $table->dropColumn('expired_at');
        });

        Schema::table('offers', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('accepted_by');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex('orders_status_created_idx');
            $table->dropConstrainedForeignId('completed_by');
            $table->dropColumn('buyer_received_at');
        });
    }
};
