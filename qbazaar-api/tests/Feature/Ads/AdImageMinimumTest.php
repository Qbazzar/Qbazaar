<?php

declare(strict_types=1);

use App\Enums\AdStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\deleteJson;

use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\Concerns\CreatesAds;

uses(RefreshDatabase::class, CreatesAds::class);

beforeEach(function (): void {
    Storage::fake('public');
    Bus::fake();
    config(['scout.driver' => null]);

    $this->seedReferenceData();
    $this->seller = User::factory()->create();
    Sanctum::actingAs($this->seller, ['*']);
});

it('refuses to delete the last photo of an ad that is no longer a draft', function (): void {
    $ad = $this->makeAd($this->seller, ['status' => AdStatus::ACTIVE->value]);
    $this->attachImageRows($ad, 1);
    $mediaId = Media::query()->where('model_id', $ad->id)->value('id');

    deleteJson("/api/v1/media/{$mediaId}")
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'AD_009');

    expect(Media::query()->where('model_id', $ad->id)->count())->toBe(1);
});

it('lets a live ad drop a photo while it keeps the minimum', function (): void {
    $ad = $this->makeAd($this->seller, ['status' => AdStatus::ACTIVE->value]);
    $this->attachImageRows($ad, 2);
    $mediaId = Media::query()->where('model_id', $ad->id)->value('id');

    deleteJson("/api/v1/media/{$mediaId}")->assertNoContent();

    expect(Media::query()->where('model_id', $ad->id)->count())->toBe(1);
});

it('lets a draft delete its only photo', function (): void {
    $ad = $this->makeAd($this->seller, ['status' => AdStatus::DRAFT->value]);
    $this->attachImageRows($ad, 1);
    $mediaId = Media::query()->where('model_id', $ad->id)->value('id');

    deleteJson("/api/v1/media/{$mediaId}")->assertNoContent();

    expect(Media::query()->where('model_id', $ad->id)->count())->toBe(0);
});
