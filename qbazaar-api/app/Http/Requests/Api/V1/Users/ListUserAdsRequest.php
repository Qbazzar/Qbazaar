<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Users;

use App\Data\Catalog\AdFeedFilters;
use App\Enums\AdSort;
use App\Http\Requests\Api\V1\Search\Concerns\ResolvesTaxonomySlugs;
use App\Http\Requests\Api\V1\Search\Concerns\ValidatesCatalogFilters;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Query string of `GET /api/v1/users/{user}/ads`: the seller page's sort and
 * its "Advanced Filters" (keyword, price range, category, place). Parameters
 * it does not name (`per_page`, `lang`) are ignored, as before.
 *
 * @queryParam sort string `latest|oldest|price_asc|price_desc`. Defaults to `latest`.
 * @queryParam q string Optional keyword (≤200 chars), every word in the title or description.
 * @queryParam price_min number Optional minimum price, up to the ad price cap.
 * @queryParam price_max number Optional maximum price, up to the ad price cap.
 * @queryParam category_id string Optional ULID; the category and everything under it.
 * @queryParam category_slug string Optional slug, resolved to category_id.
 * @queryParam location_id string Optional ULID; the place and everything under it.
 * @queryParam location_slug string Optional slug, resolved to location_id.
 * @queryParam page int Default 1.
 */
class ListUserAdsRequest extends FormRequest
{
    use ResolvesTaxonomySlugs;
    use ValidatesCatalogFilters;

    /** The orders of the seller page's sort menu; views and distance belong to the catalog. */
    private const array SORTS = [AdSort::LATEST, AdSort::OLDEST, AdSort::PRICE_ASC, AdSort::PRICE_DESC];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->resolveTaxonomySlugs();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:200'],
            'price_min' => ['nullable', ...$this->priceBoundRules()],
            'price_max' => ['nullable', ...$this->priceBoundRules()],
            'category_id' => ['nullable', 'ulid'],
            'category_slug' => ['nullable', 'string', 'max:120'],
            'location_id' => ['nullable', 'ulid'],
            'location_slug' => ['nullable', 'string', 'max:120'],
            'sort' => ['nullable', Rule::enum(AdSort::class)->only(self::SORTS)],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * A bound runs up to the ad price cap: no ad costs more, and the seller
     * page's price fields stop there.
     *
     * @return list<string>
     */
    private function priceBoundRules(): array
    {
        return ['numeric', 'min:0', 'max:' . (int) config('qbazaar.ads.price_max')];
    }

    public function withValidator(Validator $validator): void
    {
        $this->validatePriceRange($validator);
    }

    public function filters(): AdFeedFilters
    {
        return AdFeedFilters::fromParams($this->validated());
    }
}
