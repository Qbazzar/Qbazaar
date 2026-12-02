<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The exact sum of a seller's ratings, so a new review updates the
     * aggregate in one row write instead of rescanning every review:
     * rating_avg is rounded to two places and cannot be built on.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedInteger('rating_sum')->default(0)->after('rating_count');
        });

        $grammar = DB::getQueryGrammar();

        DB::table('users')
            ->where('rating_count', '>', 0)
            ->update([
                'rating_sum' => DB::table('reviews')
                    ->selectRaw('COALESCE(SUM(' . $grammar->wrap('rating') . '), 0)')
                    ->whereColumn('reviews.seller_id', 'users.id'),
            ]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('rating_sum');
        });
    }
};
