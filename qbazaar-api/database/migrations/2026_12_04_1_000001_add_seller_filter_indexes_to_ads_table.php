<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The seller page sorts a seller's active ads by price and filters them by
 * category and place (GET /users/{user}/ads); the companies directory keeps
 * the companies with an active ad in a category or place (an EXISTS probe per
 * company). ads_user_status_published_idx serves the date sorts only, so
 * each of these read every active ad of the seller; with the column after
 * (user_id, status) they read just the matching index range.
 */
return new class extends Migration
{
    private const array INDEXES = [
        'ads_user_status_price_idx' => ['user_id', 'status', 'price'],
        'ads_user_status_category_idx' => ['user_id', 'status', 'category_id'],
        'ads_user_status_location_idx' => ['user_id', 'status', 'location_id'],
    ];

    public function up(): void
    {
        Schema::table('ads', function (Blueprint $table): void {
            foreach (self::INDEXES as $name => $columns) {
                $table->index($columns, $name);
            }
        });
    }

    public function down(): void
    {
        Schema::table('ads', function (Blueprint $table): void {
            foreach (array_keys(self::INDEXES) as $name) {
                $table->dropIndex($name);
            }
        });
    }
};
