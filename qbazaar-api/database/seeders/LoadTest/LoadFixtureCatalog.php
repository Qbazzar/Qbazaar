<?php

declare(strict_types=1);

namespace Database\Seeders\LoadTest;

use App\Enums\LocationType;
use App\Models\Category;
use App\Models\Location;
use Database\Seeders\Demo\Catalog\Listings;
use Database\Seeders\Demo\DemoRandom;

/**
 * The reference taxonomy the fixtures are spread over, read once per run as
 * plain arrays: the leaf categories the demo catalog has listings for, and
 * the districts. Categories are not generated; the web and the apps link to
 * the real slugs.
 *
 * @phpstan-type FixtureCategory array{id: string, slug: string, parent_slug: string}
 * @phpstan-type FixtureDistrict array{id: string, lat: float|string|null, lng: float|string|null, name: array{ar: string, en: string}}
 */
final readonly class LoadFixtureCatalog
{
    /**
     * @param list<FixtureCategory> $categories
     * @param list<FixtureDistrict> $districts
     */
    public function __construct(
        public array $categories,
        public array $districts,
    ) {}

    /**
     * @throws LoadFixtureException when the reference data has not been seeded
     */
    public static function load(): self
    {
        $slugs = (new Listings(new DemoRandom))->categorySlugs();

        $categories = Category::query()
            ->active()
            ->whereIn('slug', $slugs)
            ->whereNotNull('parent_id')
            ->with('parent:id,slug')
            ->orderBy('slug')
            ->get()
            ->map(static fn (Category $category): array => [
                'id' => $category->id,
                'slug' => $category->slug,
                'parent_slug' => (string) $category->parent?->slug,
            ])
            ->values()
            ->all();

        $districts = Location::query()
            ->active()
            ->where('type', LocationType::DISTRICT->value)
            ->orderBy('slug')
            ->get()
            ->map(static fn (Location $district): array => [
                'id' => $district->id,
                'lat' => $district->lat,
                'lng' => $district->lng,
                'name' => ['ar' => $district->getLocalizedName('ar'), 'en' => $district->getLocalizedName('en')],
            ])
            ->values()
            ->all();

        if ($categories === [] || $districts === []) {
            throw new LoadFixtureException('Categories and districts are missing. Seed the reference data first (php artisan db:seed --class=CategorySeeder, LocationSeeder).');
        }

        return new self($categories, $districts);
    }
}
