<?php

declare(strict_types=1);

use App\Enums\AdStatus;
use App\Models\Ad;
use App\Models\Category;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\getJson;

use Tests\Concerns\CreatesAds;

uses(RefreshDatabase::class, CreatesAds::class);

beforeEach(function (): void {
    $this->seedReferenceData();

    $this->city = Location::query()->whereNull('parent_id')->whereHas('children')->firstOrFail();
    $this->district = Location::query()->where('parent_id', $this->city->id)->firstOrFail();
    $this->elsewhere = Location::query()->whereNull('parent_id')->whereKeyNot($this->city->id)->firstOrFail();

    $this->companyWithAd = function (string $name, string $categorySlug, Location $place, string $status = 'active'): User {
        $company = User::factory()->business()->create(['full_name' => $name]);
        $category = Category::query()->where('slug', $categorySlug)->firstOrFail();
        $ad = $status === 'active' ? Ad::factory()->active() : Ad::factory()->state(['status' => AdStatus::from($status)->value]);
        $ad->create(['user_id' => $company->id, 'category_id' => $category->id, 'location_id' => $place->id]);

        return $company;
    };
    $this->idsOf = fn (string $query): array => collect(getJson('/api/v1/companies' . $query)->assertOk()->json('data'))
        ->pluck('id')
        ->all();
});

it('keeps the companies with an active ad in a category or under it', function (): void {
    $dealer = ($this->companyWithAd)('Doha Motors', 'cars', $this->district);
    ($this->companyWithAd)('Lusail Furniture', 'furniture', $this->elsewhere);
    ($this->companyWithAd)('Draft Motors', 'cars', $this->district, AdStatus::DRAFT->value);
    $vehicles = Category::query()->where('slug', 'vehicles')->firstOrFail();

    expect(($this->idsOf)('?category_slug=vehicles'))->toBe([$dealer->id])
        ->and(($this->idsOf)('?category_id=' . $vehicles->id))->toBe([$dealer->id]);

    getJson('/api/v1/companies?category_slug=cars')
        ->assertOk()
        ->assertJsonPath('meta.total', 1);
});

it('keeps the companies with an active ad in a place or under it', function (): void {
    $dealer = ($this->companyWithAd)('Doha Motors', 'cars', $this->district);
    $shop = ($this->companyWithAd)('Lusail Furniture', 'furniture', $this->elsewhere);

    expect(($this->idsOf)('?location_slug=' . $this->city->slug))->toBe([$dealer->id])
        ->and(($this->idsOf)('?location_id=' . $this->elsewhere->id))->toBe([$shop->id]);
});

it('wants the category and the place on the same ad, and the name too', function (): void {
    $dealer = ($this->companyWithAd)('Doha Motors', 'cars', $this->district);
    $mixed = ($this->companyWithAd)('Mixed Traders', 'cars', $this->elsewhere);
    Ad::factory()->active()->create([
        'user_id' => $mixed->id,
        'category_id' => Category::query()->where('slug', 'furniture')->value('id'),
        'location_id' => $this->district->id,
    ]);

    expect(($this->idsOf)('?category_slug=vehicles&location_slug=' . $this->city->slug))->toBe([$dealer->id])
        ->and(($this->idsOf)('?q=mixed&category_slug=cars'))->toBe([$mixed->id])
        ->and(($this->idsOf)('?q=doha&location_id=' . $this->elsewhere->id))->toBe([]);
});

it('puts a featured match first', function (): void {
    $popular = ($this->companyWithAd)('Popular Motors', 'cars', $this->district);
    $popular->forceFill(['followers_count' => 50])->save();
    $featured = ($this->companyWithAd)('Featured Motors', 'cars', $this->district);
    $featured->businessProfile()->create(['business_name' => 'Featured Motors'])->forceFill(['featured_position' => 1])->save();

    expect(($this->idsOf)('?category_slug=cars'))->toBe([$featured->id, $popular->id]);
});

it('ignores a slug it does not know, like the search does', function (): void {
    $dealer = ($this->companyWithAd)('Doha Motors', 'cars', $this->district);

    expect(($this->idsOf)('?category_slug=no-such-category&location_slug=nowhere'))->toBe([$dealer->id]);
});

it('refuses malformed filters', function (string $query, string $field): void {
    getJson('/api/v1/companies' . $query)
        ->assertStatus(422)
        ->assertJsonValidationErrors([$field], 'error.details');
})->with([
    'category id' => ['?category_id=cars', 'category_id'],
    'location id' => ['?location_id=12', 'location_id'],
    'long slug' => ['?category_slug=' . str_repeat('a', 121), 'category_slug'],
]);
