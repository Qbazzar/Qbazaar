<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A review is now written for a completed order (BE-20.7): one per
     * order, so a buyer with two completed orders on one multi-quantity ad
     * can rate each. Reviews written before keep order_id NULL; NULLs never
     * collide in the unique index on MariaDB, MySQL or SQLite.
     *
     * The order of the two calls matters on MariaDB and MySQL: the foreign
     * key on reviewer_id is backed by the unique (reviewer_id, ad_id) index,
     * so dropping it first fails with errno 1553. The plain reviewer index
     * is created first to take over, and it also serves "reviews I wrote"
     * (data export, account erasure).
     */
    public function up(): void
    {
        Schema::table('reviews', function (Blueprint $table): void {
            $table->ulid('order_id')->nullable()->after('id');

            // Declared before the foreign key so MariaDB reuses it instead of adding its own.
            $table->unique('order_id', 'reviews_order_unique');
            $table->foreign('order_id')->references('id')->on('orders')->nullOnDelete();
            $table->index('reviewer_id', 'reviews_reviewer_idx');
        });

        Schema::table('reviews', function (Blueprint $table): void {
            $table->dropUnique(['reviewer_id', 'ad_id']);
        });
    }

    /**
     * Fails when one reviewer has since reviewed the same ad twice (two
     * orders), which the old unique index cannot hold.
     */
    public function down(): void
    {
        Schema::table('reviews', function (Blueprint $table): void {
            $table->unique(['reviewer_id', 'ad_id']);
        });

        Schema::table('reviews', function (Blueprint $table): void {
            $table->dropForeign(['order_id']);
            $table->dropUnique('reviews_order_unique');
            $table->dropIndex('reviews_reviewer_idx');
            $table->dropColumn('order_id');
        });
    }
};
