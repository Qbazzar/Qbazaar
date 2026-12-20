<?php

declare(strict_types=1);

namespace App\Services\Search;

use App\Models\Ad;
use App\Models\SavedSearch;
use App\Services\Catalog\CategoryHierarchy;
use App\Services\Catalog\LocationHierarchy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Decides which saved searches a newly live ad satisfies, with the same
 * meaning `/search` gives each filter.
 *
 * {@see candidates()} narrows in SQL on the indexed criteria columns: a
 * parent category or location also matches ads in its descendants, and a
 * price range never matches an ad without a price. {@see matchesDetails()}
 * then checks the keyword and custom-field filters, which only exist in the
 * JSON, on the rows that are left.
 */
class SavedSearchMatcher
{
    public function __construct(
        private readonly CategoryHierarchy $categories,
        private readonly LocationHierarchy $locations,
    ) {}

    /**
     * @return Builder<SavedSearch>
     */
    public function candidates(Ad $ad): Builder
    {
        return SavedSearch::query()
            ->where('alerts_enabled', true)
            ->where('user_id', '!=', $ad->user_id)
            // A block pair never gets alerts about each other's ads; AdAudienceNotifier checks again at send time.
            ->whereNotIn('user_id', DB::table('user_blocks')->where('blocker_id', $ad->user_id)->select('blocked_id'))
            ->whereNotIn('user_id', DB::table('user_blocks')->where('blocked_id', $ad->user_id)->select('blocker_id'))
            ->where(fn (Builder $q) => $q->whereNull('category_id')->orWhereIn('category_id', $this->categories->pathTo($ad->category_id)))
            ->where(fn (Builder $q) => $q->whereNull('location_id')->orWhereIn('location_id', $this->locations->pathTo($ad->location_id)))
            ->where(fn (Builder $q) => $q->whereNull('price_type')->orWhere('price_type', $ad->price_type->value))
            ->where(fn (Builder $q) => $q->whereNull('condition')->when(
                $ad->condition !== null,
                fn (Builder $q) => $q->orWhere('condition', $ad->condition?->value),
            ))
            ->when(
                $ad->price === null,
                fn (Builder $q) => $q->whereNull('price_min')->whereNull('price_max'),
                fn (Builder $q) => $q
                    ->where(fn (Builder $min) => $min->whereNull('price_min')->orWhere('price_min', '<=', $ad->price))
                    ->where(fn (Builder $max) => $max->whereNull('price_max')->orWhere('price_max', '>=', $ad->price)),
            );
    }

    /**
     * @param array<string, mixed> $params
     */
    public function matchesDetails(Ad $ad, array $params): bool
    {
        return $this->matchesKeyword($ad, $params['q'] ?? null)
            && $this->matchesAdFlags($ad, $params)
            && $this->matchesRadius($ad, $params)
            && $this->matchesCustomFields($ad, $params['custom_fields'] ?? null);
    }

    /**
     * Plain column filters of `/search`: a blank value never narrows, and
     * `buy_now=false` is the same as not asking.
     *
     * @param array<string, mixed> $params
     */
    private function matchesAdFlags(Ad $ad, array $params): bool
    {
        $columns = ['ad_type' => $ad->ad_type->value, 'shipping' => $ad->shipping->value, 'seller_type' => $ad->seller_type->value];

        foreach ($columns as $key => $actual) {
            $wanted = $params[$key] ?? null;

            if (is_string($wanted) && $wanted !== '' && $wanted !== $actual) {
                return false;
            }
        }

        return ! filter_var($params['buy_now'] ?? false, FILTER_VALIDATE_BOOLEAN) || $ad->acceptsBuyNow();
    }

    /**
     * An ad without coordinates is outside any radius, as in the search engine's geo filter.
     *
     * @param array<string, mixed> $params
     */
    private function matchesRadius(Ad $ad, array $params): bool
    {
        if (! is_numeric($params['lat'] ?? null) || ! is_numeric($params['lng'] ?? null) || ! is_numeric($params['radius_km'] ?? null)) {
            return true;
        }

        if ($ad->latitude === null || $ad->longitude === null) {
            return false;
        }

        return $this->distanceKm((float) $params['lat'], (float) $params['lng'], (float) $ad->latitude, (float) $ad->longitude) <= (float) $params['radius_km'];
    }

    private function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 6371.0 * 2 * asin(min(1.0, sqrt($a)));
    }

    /**
     * Every word of the keyword must appear in the title or description.
     */
    private function matchesKeyword(Ad $ad, mixed $keyword): bool
    {
        if (! is_string($keyword) || trim($keyword) === '') {
            return true;
        }

        $haystack = mb_strtolower($ad->title . ' ' . $ad->description);

        foreach (preg_split('/\s+/u', mb_strtolower(trim($keyword))) ?: [] as $word) {
            if (! str_contains($haystack, $word)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Same shape as `/search`: `{make: "Toyota"}` for equality,
     * `{year: {min: 2015, max: 2020}}` for a range.
     */
    private function matchesCustomFields(Ad $ad, mixed $filters): bool
    {
        if (! is_array($filters)) {
            return true;
        }

        $fields = is_array($ad->custom_fields) ? $ad->custom_fields : [];

        foreach ($filters as $key => $expected) {
            if (! is_string($key) || preg_match('/^[a-z0-9_]+$/i', $key) !== 1) {
                continue;
            }

            if (! $this->matchesField($fields[$key] ?? null, $expected)) {
                return false;
            }
        }

        return true;
    }

    private function matchesField(mixed $actual, mixed $expected): bool
    {
        if (is_array($expected)) {
            $min = $expected['min'] ?? null;
            $max = $expected['max'] ?? null;

            if (! is_numeric($min) && ! is_numeric($max)) {
                return true;
            }

            return is_numeric($actual)
                && (! is_numeric($min) || (float) $actual >= (float) $min)
                && (! is_numeric($max) || (float) $actual <= (float) $max);
        }

        if (! is_string($expected) || $expected === '') {
            return true;
        }

        // A multiselect value is a list, which matches when it holds the expected value.
        foreach (is_array($actual) ? $actual : [$actual] as $value) {
            if (is_scalar($value) && mb_strtolower((string) $value) === mb_strtolower($expected)) {
                return true;
            }
        }

        return false;
    }
}
