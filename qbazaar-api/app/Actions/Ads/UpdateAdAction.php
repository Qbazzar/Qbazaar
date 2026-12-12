<?php

declare(strict_types=1);

namespace App\Actions\Ads;

use App\Enums\AdStatus;
use App\Events\Ads\AdPriceDropped;
use App\Models\Ad;
use App\Models\Category;
use App\Services\Ads\AdLifecycleService;
use App\Services\Ads\CustomFieldsValidator;
use Illuminate\Support\Facades\DB;

/**
 * Applies a seller's partial update to an ad.
 *
 * A live ad whose reviewable content changes goes back to PENDING, otherwise
 * an approved listing could be swapped for prohibited content after review.
 * Price, condition and location edits stay live.
 */
class UpdateAdAction
{
    private const REVIEWABLE_ATTRIBUTES = [
        'title',
        'description',
        'category_id',
        'custom_fields',
    ];

    public function __construct(
        private readonly AdLifecycleService $lifecycle,
        private readonly CustomFieldsValidator $customFields,
    ) {}

    /**
     * @param array<string, mixed> $attributes
     */
    public function __invoke(Ad $ad, array $attributes): Ad
    {
        return DB::transaction(function () use ($ad, $attributes): Ad {
            /** @var Ad $locked */
            $locked = Ad::query()->lockForUpdate()->findOrFail($ad->getKey());

            $previousPrice = $locked->price;

            $locked->fill($attributes);
            $this->dropStaleCustomFields($locked);

            $needsReview = $locked->status === AdStatus::ACTIVE
                && $locked->isDirty(self::REVIEWABLE_ATTRIBUTES);

            $locked->save();

            if ($needsReview) {
                $this->lifecycle->submitForReview($locked);
            } elseif ($locked->status === AdStatus::ACTIVE && $this->isPriceDrop($previousPrice, $locked->price)) {
                $newPrice = (string) $locked->price;
                DB::afterCommit(fn () => AdPriceDropped::dispatch($locked, (string) $previousPrice, $newPrice));
            }

            return $locked;
        });
    }

    /** Answers that belong to the previous category must not follow the ad into the new one. */
    private function dropStaleCustomFields(Ad $ad): void
    {
        if (! $ad->isDirty('category_id') || ! is_array($ad->custom_fields)) {
            return;
        }

        $category = Category::query()->find($ad->category_id);

        if ($category !== null) {
            $kept = $this->customFields->onlyDefinedBy($category, $ad->custom_fields);
            $ad->custom_fields = $kept === [] ? null : $kept;
        }
    }

    private function isPriceDrop(?string $previous, ?string $current): bool
    {
        return $previous !== null && $current !== null && (float) $current < (float) $previous;
    }
}
