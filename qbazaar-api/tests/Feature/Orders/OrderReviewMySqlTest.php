<?php

declare(strict_types=1);

use App\Enums\AdStatus;
use App\Models\Ad;
use App\Models\Review;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Database\Seeders\LocationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

use function Pest\Laravel\seed;

/*
 * The reviews migration and the rating aggregate on a real InnoDB (CI job
 * "API · MySQL locking"): MySQL and MariaDB apply an UPDATE's SET list left
 * to right and refuse to drop an index a foreign key still needs, which
 * SQLite never shows.
 */
uses(RefreshDatabase::class)->group('mysql');

beforeEach(function (): void {
    if (DB::getDriverName() !== 'mysql') {
        $this->markTestSkipped('Only MySQL evaluates the SET list left to right.');
    }

    config(['scout.driver' => null]);
    seed([CategorySeeder::class, LocationSeeder::class]);
});

it('swaps the reviewer and ad unique index for one review per order', function (): void {
    $indexes = collect(Schema::getIndexes('reviews'))->keyBy('name');
    $orderForeignKey = collect(Schema::getForeignKeys('reviews'))->firstWhere('columns', ['order_id']);

    expect($indexes->get('reviews_order_unique'))->toMatchArray(['columns' => ['order_id'], 'unique' => true])
        ->and($indexes->get('reviews_reviewer_idx'))->toMatchArray(['columns' => ['reviewer_id'], 'unique' => false])
        ->and($indexes->has('reviews_reviewer_id_ad_id_unique'))->toBeFalse()
        ->and($orderForeignKey)->toMatchArray(['foreign_table' => 'orders', 'on_delete' => 'set null']);
});

it('adds each rating to the aggregate from the old sum and count', function (): void {
    $seller = User::factory()->create();
    $reviewer = User::factory()->create();
    $ad = Ad::factory()->create(['user_id' => $seller->id, 'status' => AdStatus::ACTIVE->value]);

    foreach ([5, 4, 4] as $rating) {
        Review::query()->create(['ad_id' => $ad->id, 'seller_id' => $seller->id, 'reviewer_id' => $reviewer->id, 'rating' => $rating]);
    }

    $fresh = User::query()->findOrFail($seller->id);
    expect([(string) $fresh->rating_avg, $fresh->rating_count, $fresh->rating_sum])->toBe(['4.33', 3, 13]);

    Review::recalculate($seller->id);

    $recounted = User::query()->findOrFail($seller->id);
    expect([(string) $recounted->rating_avg, $recounted->rating_count, $recounted->rating_sum])->toBe(['4.33', 3, 13]);
});
