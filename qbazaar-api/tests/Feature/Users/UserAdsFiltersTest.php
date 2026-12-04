<?php

declare(strict_types=1);

use App\Models\Ad;
use App\Models\Category;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

use function Pest\Laravel\getJson;

use Tests\Concerns\CreatesAds;

uses(RefreshDatabase::class, CreatesAds::class);

beforeEach(function (): void {
    $this->seedReferenceData();
    $this->seller = User::factory()->business()->create();

    $this->listAd = fn (array $attributes): Ad => Ad::factory()->active()->create([
        'user_id' => $this->seller->id,
        'description' => 'Listed by the seller.',
        ...$attributes,
    ]);
    $this->idsOf = fn (string $query): array => collect(getJson('/api/v1/users/' . $this->seller->id . '/ads' . $query)->assertOk()->json('data'))
        ->pluck('id')
        ->all();
});

it('sorts the seller\'s ads by date and by price', function (): void {
    $cheapOld = ($this->listAd)(['price' => 100, 'published_at' => now()->subDays(3)]);
    $dearMiddle = ($this->listAd)(['price' => 900, 'published_at' => now()->subDays(2)]);
    $middleNew = ($this->listAd)(['price' => 500, 'published_at' => now()->subDay()]);

    expect(($this->idsOf)(''))->toBe([$middleNew->id, $dearMiddle->id, $cheapOld->id])
        ->and(($this->idsOf)('?sort=latest'))->toBe([$middleNew->id, $dearMiddle->id, $cheapOld->id])
        ->and(($this->idsOf)('?sort=oldest'))->toBe([$cheapOld->id, $dearMiddle->id, $middleNew->id])
        ->and(($this->idsOf)('?sort=price_asc'))->toBe([$cheapOld->id, $middleNew->id, $dearMiddle->id])
        ->and(($this->idsOf)('?sort=price_desc'))->toBe([$dearMiddle->id, $middleNew->id, $cheapOld->id]);
});

it('refuses a sort the seller page does not offer', function (string $sort): void {
    getJson('/api/v1/users/' . $this->seller->id . '/ads?sort=' . $sort)
        ->assertStatus(422)
        ->assertJsonValidationErrors(['sort'], 'error.details');
})->with(['most_viewed', 'distance', 'price_desc_id']);

it('filters by keyword and price range, and counts what matches', function (): void {
    $villa = ($this->listAd)(['title' => 'Sea view villa', 'price' => 2500000]);
    ($this->listAd)(['title' => 'Studio flat', 'price' => 4000]);
    $cheapVilla = ($this->listAd)(['title' => 'Villa with garden', 'price' => 900000]);

    getJson('/api/v1/users/' . $this->seller->id . '/ads?q=villa&sort=price_asc')
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.0.id', $cheapVilla->id)
        ->assertJsonPath('data.1.id', $villa->id);

    getJson('/api/v1/users/' . $this->seller->id . '/ads?price_min=1000000')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $villa->id);

    expect(($this->idsOf)('?price_max=5000'))->toHaveCount(1)
        ->and(($this->idsOf)('?q=villa&price_max=1000000'))->toBe([$cheapVilla->id]);
});

it('filters by a category or a place with everything under it, by slug or id', function (): void {
    $vehicles = Category::query()->where('slug', 'vehicles')->firstOrFail();
    $cars = Category::query()->where('slug', 'cars')->firstOrFail();
    $furniture = Category::query()->where('slug', 'furniture')->firstOrFail();
    $city = Location::query()->whereNull('parent_id')->whereHas('children')->firstOrFail();
    $district = Location::query()->where('parent_id', $city->id)->firstOrFail();
    $elsewhere = Location::query()->whereNull('parent_id')->whereKeyNot($city->id)->firstOrFail();

    $car = ($this->listAd)(['category_id' => $cars->id, 'location_id' => $district->id]);
    $sofa = ($this->listAd)(['category_id' => $furniture->id, 'location_id' => $elsewhere->id]);

    expect(($this->idsOf)('?category_slug=vehicles'))->toBe([$car->id])
        ->and(($this->idsOf)('?category_id=' . $vehicles->id))->toBe([$car->id])
        ->and(($this->idsOf)('?location_slug=' . $city->slug))->toBe([$car->id])
        ->and(($this->idsOf)('?location_id=' . $elsewhere->id))->toBe([$sofa->id])
        ->and(($this->idsOf)('?category_slug=vehicles&location_id=' . $elsewhere->id))->toBe([]);
});

it('keeps other sellers\' ads out of every filter', function (): void {
    $own = ($this->listAd)(['title' => 'Office desk', 'price' => 300]);
    Ad::factory()->active()->create([
        'user_id' => User::factory()->business()->create()->id,
        'title' => 'Office desk',
        'description' => 'Listed by another seller.',
        'price' => 300,
    ]);

    expect(($this->idsOf)('?q=desk&price_max=300&sort=price_desc'))->toBe([$own->id]);
});

it('refuses a reversed price range and malformed filters', function (string $query, string $field): void {
    getJson('/api/v1/users/' . $this->seller->id . '/ads' . $query)
        ->assertStatus(422)
        ->assertJsonValidationErrors([$field], 'error.details');
})->with([
    'reversed range' => ['?price_min=500&price_max=100', 'price_max'],
    'negative price' => ['?price_min=-1', 'price_min'],
    'not a ulid' => ['?category_id=cars', 'category_id'],
    'long keyword' => ['?q=' . str_repeat('a', 201), 'q'],
]);

it('takes a price bound up to the ad price cap and refuses one above it', function (string $field): void {
    $cap = (int) config('qbazaar.ads.price_max');
    $ad = ($this->listAd)(['price' => $cap]);
    $url = '/api/v1/users/' . $this->seller->id . '/ads?' . $field . '=';

    expect(($this->idsOf)('?' . $field . '=' . $cap))->toBe([$ad->id]);

    foreach ([(string) ($cap + 1), '1e22', str_repeat('9', 22)] as $aboveCap) {
        getJson($url . $aboveCap)
            ->assertStatus(422)
            ->assertJsonValidationErrors([$field], 'error.details');
    }
})->with(['price_min', 'price_max']);

it('ignores the parameters it does not filter on', function (): void {
    $ad = ($this->listAd)([]);

    expect(($this->idsOf)('?per_page=5&lang=ar&tab=ads'))->toBe([$ad->id])
        ->and(($this->idsOf)('?category_slug=no-such-category'))->toBe([$ad->id]);
});

it('has the seller indexes the sorts and filters read', function (string $index, array $columns): void {
    $found = collect(Schema::getIndexes('ads'))->firstWhere('name', $index);

    expect($found['columns'] ?? null)->toBe($columns);
})->with([
    ['ads_user_status_price_idx', ['user_id', 'status', 'price']],
    ['ads_user_status_category_idx', ['user_id', 'status', 'category_id']],
    ['ads_user_status_location_idx', ['user_id', 'status', 'location_id']],
]);
