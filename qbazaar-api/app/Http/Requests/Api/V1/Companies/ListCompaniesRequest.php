<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Companies;

use App\Data\Users\CompanyDirectoryFilters;
use App\Http\Requests\Api\V1\Search\Concerns\ResolvesTaxonomySlugs;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Query string for `GET /api/v1/companies`.
 *
 * @queryParam q string Optional search on the business or account name (≤100 chars).
 * @queryParam category_id string Optional ULID: companies with an active ad in this category or under it.
 * @queryParam category_slug string Optional slug, resolved to category_id.
 * @queryParam location_id string Optional ULID: companies with an active ad in this place or under it.
 * @queryParam location_slug string Optional slug, resolved to location_id.
 * @queryParam page int Default 1.
 */
class ListCompaniesRequest extends FormRequest
{
    use ResolvesTaxonomySlugs;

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
            'q' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'ulid'],
            'category_slug' => ['nullable', 'string', 'max:120'],
            'location_id' => ['nullable', 'ulid'],
            'location_slug' => ['nullable', 'string', 'max:120'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function filters(): CompanyDirectoryFilters
    {
        $term = $this->validated('q');

        return new CompanyDirectoryFilters(
            term: is_string($term) ? trim($term) : null,
            categoryId: $this->ulid('category_id'),
            locationId: $this->ulid('location_id'),
        );
    }

    private function ulid(string $key): ?string
    {
        $value = $this->validated($key);

        // Stored ULIDs are lower-case.
        return is_string($value) && $value !== '' ? strtolower($value) : null;
    }
}
