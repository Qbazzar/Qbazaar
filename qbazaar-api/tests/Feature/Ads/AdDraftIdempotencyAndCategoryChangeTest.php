<?php

declare(strict_types=1);

use App\Enums\AdStatus;
use App\Models\Ad;
use App\Models\Category;
use App\Models\Location;
use App\Models\User;
use App\Services\Catalog\CategoryFields;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

use Tests\Concerns\CreatesAds;

uses(RefreshDatabase::class, CreatesAds::class);

beforeEach(function (): void {
    $this->seedReferenceData();
    Cache::flush();
    $this->user = User::factory()->create();
    Sanctum::actingAs($this->user, ['*']);

    $this->payload = [
        'category_id' => Category::query()->leaf()->whereNull('custom_fields')->value('id'),
        'location_id' => Location::query()->value('id'),
        'title' => 'Vintage camera for sale',
        'description' => 'A well-kept vintage camera with original packaging and lens.',
        'price' => 1200,
        'price_type' => 'fixed',
    ];
});

it('returns the same draft when a create is retried with the same key', function (): void {
    $headers = ['X-Idempotency-Key' => 'draft_create_' . str_repeat('k', 20)];

    $first = postJson('/api/v1/ads', $this->payload, $headers)->assertCreated();
    $retry = postJson('/api/v1/ads', $this->payload, $headers)->assertCreated();

    expect($retry->json('data.id'))->toBe($first->json('data.id'))
        ->and($retry->headers->get('X-Idempotent-Replay'))->toBe('true')
        ->and(Ad::query()->where('user_id', $this->user->id)->count())->toBe(1);
});

it('creates a separate draft for a new key', function (): void {
    postJson('/api/v1/ads', $this->payload, ['X-Idempotency-Key' => 'draft_create_' . str_repeat('a', 20)])->assertCreated();
    postJson('/api/v1/ads', $this->payload, ['X-Idempotency-Key' => 'draft_create_' . str_repeat('b', 20)])->assertCreated();

    expect(Ad::query()->where('user_id', $this->user->id)->count())->toBe(2);
});

it('does not share a create key between two accounts', function (): void {
    $headers = ['X-Idempotency-Key' => 'draft_create_' . str_repeat('s', 20)];
    $mine = postJson('/api/v1/ads', $this->payload, $headers)->assertCreated()->json('data.id');

    Sanctum::actingAs(User::factory()->create(), ['*']);
    $theirs = postJson('/api/v1/ads', $this->payload, $headers)->assertCreated()->json('data.id');

    expect($theirs)->not->toBe($mine);
});

function categoryWithoutFuelType(): Category
{
    return Category::query()->leaf()->get()->first(
        fn (Category $c): bool => ! in_array('fuel_type', array_column(app(CategoryFields::class)->effective($c->id), 'key'), true),
    );
}

it('drops answers of the old category when only the category changes', function (): void {
    $ad = $this->makeAd($this->user, [
        'status' => AdStatus::DRAFT->value,
        'category_id' => Category::query()->where('slug', 'cars')->value('id'),
        'custom_fields' => ['fuel_type' => 'petrol'],
    ]);

    putJson("/api/v1/ads/{$ad->id}", ['category_id' => categoryWithoutFuelType()->id])->assertOk();

    expect($ad->fresh()->custom_fields)->toBeNull();
});

it('keeps the answers the new category also asks for', function (): void {
    $cars = Category::query()->where('slug', 'cars')->value('id');
    $ad = $this->makeAd($this->user, [
        'status' => AdStatus::DRAFT->value,
        'category_id' => $cars,
        'custom_fields' => ['fuel_type' => 'petrol'],
    ]);

    putJson("/api/v1/ads/{$ad->id}", ['title' => 'A renamed vintage camera'])->assertOk();

    expect($ad->fresh()->custom_fields)->toBe(['fuel_type' => 'petrol']);
});
