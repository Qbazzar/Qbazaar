<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Search\Concerns;

use App\Models\Category;
use App\Models\Location;

/**
 * `category_slug` / `location_slug` resolved to `category_id` / `location_id`
 * before the validator runs, so the rest of the request only deals with ids.
 * A slug that names no row is not an error: it is left out, as a stale link
 * from an old page should still open the list.
 */
trait ResolvesTaxonomySlugs
{
    protected function resolveTaxonomySlugs(): void
    {
        $resolved = array_filter([
            'category_id' => $this->idOfSlug(Category::class, $this->query('category_slug')),
            'location_id' => $this->idOfSlug(Location::class, $this->query('location_slug')),
        ]);

        if ($resolved !== []) {
            $this->merge($resolved);
        }
    }

    /**
     * @param class-string<Category|Location> $model
     */
    private function idOfSlug(string $model, mixed $slug): ?string
    {
        if (! is_string($slug) || $slug === '') {
            return null;
        }

        $id = $model::query()->where('slug', $slug)->value('id');

        return is_string($id) ? $id : null;
    }
}
