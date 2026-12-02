<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A buyer's review of a seller after a completed order.
 *
 * One per order; reviews written before orders existed have no order. The
 * seller's rating_avg / rating_count / rating_sum are denormalised onto the
 * users table so profile reads stay a single cheap column lookup: a new
 * review adds itself in one row update, and the rare edit or removal
 * recomputes them from the reviews.
 *
 * @property string $id
 * @property string|null $order_id
 * @property string $ad_id
 * @property string $seller_id
 * @property string $reviewer_id
 * @property int $rating
 * @property string|null $comment
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Order|null $order
 */
class Review extends Model
{
    use HasUlids;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'order_id',
        'ad_id',
        'seller_id',
        'reviewer_id',
        'rating',
        'comment',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rating' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::created(static fn (Review $review) => self::applyToSeller($review->seller_id, $review->rating));
        static::updated(static fn (Review $review) => self::recalculate($review->seller_id));
        static::deleted(static fn (Review $review) => self::recalculate($review->seller_id));
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Ad, $this> */
    public function ad(): BelongsTo
    {
        return $this->belongsTo(Ad::class);
    }

    /** @return BelongsTo<User, $this> */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    /**
     * Adds one new rating to the seller's aggregate in a single atomic row
     * update. rating_avg comes first so it reads the old sum and count on
     * every engine: MariaDB and MySQL apply SET left to right, SQLite reads
     * the row as it was. The `* 1.0` keeps SQLite from dividing integers.
     */
    public static function applyToSeller(string $sellerId, int $rating): void
    {
        $grammar = DB::getQueryGrammar();
        $sum = $grammar->wrap('rating_sum');
        $count = $grammar->wrap('rating_count');

        User::query()->whereKey($sellerId)->update([
            'rating_avg' => DB::raw("ROUND(({$sum} + {$rating}) * 1.0 / ({$count} + 1), 2)"),
            'rating_sum' => DB::raw("{$sum} + {$rating}"),
            'rating_count' => DB::raw("{$count} + 1"),
        ]);
    }

    /**
     * Recomputes the sellers' aggregates from their reviews, in one
     * statement whatever the number of sellers.
     */
    public static function recalculate(string ...$sellerIds): void
    {
        if ($sellerIds === []) {
            return;
        }

        $rating = DB::getQueryGrammar()->wrap('rating');
        $ofSeller = static fn (string $aggregate): Builder => DB::table('reviews')
            ->selectRaw($aggregate)
            ->whereColumn('reviews.seller_id', 'users.id');

        User::query()->whereKey(array_values(array_unique($sellerIds)))->update([
            'rating_avg' => $ofSeller("COALESCE(ROUND(AVG({$rating}), 2), 0)"),
            'rating_sum' => $ofSeller("COALESCE(SUM({$rating}), 0)"),
            'rating_count' => $ofSeller('COUNT(*)'),
        ]);
    }
}
