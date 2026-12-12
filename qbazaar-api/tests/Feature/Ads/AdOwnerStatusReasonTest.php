<?php

declare(strict_types=1);

use App\Enums\AdStatus;
use App\Enums\SanctionReason;
use App\Models\User;
use App\Notifications\Ads\AdRejectedNotification;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

use Tests\Concerns\CreatesAds;

uses(RefreshDatabase::class, CreatesAds::class);

beforeEach(function (): void {
    $this->withoutVite();
    config(['scout.driver' => null]);
    Storage::fake('public');
    Storage::fake('local');

    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seedReferenceData();
    $this->seller = User::factory()->create();
    $this->staff = User::factory()->create()->assignRole('super_admin');
});

function rejectAs(User $staff, string $adId, array $body): TestResponse
{
    return test()->actingAs($staff)->post("/admin/ads/{$adId}/reject", $body);
}

it('lets the owner replace the photos of a rejected ad', function (): void {
    Bus::fake();
    $ad = $this->makeAd($this->seller, ['status' => AdStatus::REJECTED->value]);
    Sanctum::actingAs($this->seller, ['*']);

    postJson("/api/v1/ads/{$ad->id}/images", ['images' => [UploadedFile::fake()->image('new.jpg', 800, 600)]])
        ->assertCreated();

    expect($ad->fresh()->getMedia('images'))->toHaveCount(1);
});

it('still refuses photo changes on a suspended or sold ad', function (AdStatus $status): void {
    $ad = $this->makeAd($this->seller, ['status' => $status->value]);
    Sanctum::actingAs($this->seller, ['*']);

    postJson("/api/v1/ads/{$ad->id}/images", ['images' => [UploadedFile::fake()->image('x.jpg')]])
        ->assertForbidden();
})->with([AdStatus::BLOCKED, AdStatus::SOLD, AdStatus::EXPIRED]);

it('tells the owner why a rejected ad was rejected, without the staff note', function (): void {
    $ad = $this->makeAd($this->seller, ['status' => AdStatus::PENDING->value]);

    rejectAs($this->staff, $ad->id, ['reason' => 'duplicate', 'reason_note' => 'secret staff remark'])
        ->assertRedirect()->assertSessionHasNoErrors();

    Sanctum::actingAs($this->seller, ['*']);
    $detail = getJson("/api/v1/ads/{$ad->id}")->assertOk()
        ->assertJsonPath('data.status', 'rejected')
        ->assertJsonPath('data.status_reason.code', 'duplicate')
        ->assertJsonPath('data.status_reason.label', SanctionReason::DUPLICATE->userLabel(app()->getLocale()));
    expect($detail->getContent())->not->toContain('secret staff remark');

    $row = collect(getJson('/api/v1/account/ads')->assertOk()->json('data'))->firstWhere('id', $ad->id);
    expect($row['status_reason']['code'])->toBe('duplicate')
        ->and(json_encode($row))->not->toContain('secret staff remark');
});

it('tells the owner why a suspended ad was suspended, in the language of the request', function (): void {
    $ad = $this->makeAd($this->seller, ['status' => AdStatus::ACTIVE->value, 'published_at' => now()]);

    $this->actingAs($this->staff)->post("/admin/ads/{$ad->id}/suspend", ['reason' => 'fraud'])->assertSessionHasNoErrors();

    Sanctum::actingAs($this->seller, ['*']);
    $row = collect(getJson('/api/v1/account/ads?lang=ar')->assertOk()->json('data'))->firstWhere('id', $ad->id);

    expect($row['status'])->toBe('blocked')
        ->and($row['status_reason']['code'])->toBe('fraud')
        ->and($row['status_reason']['label'])->not->toBe('');
});

it('shows no reason on ads that are not rejected or suspended', function (): void {
    $ad = $this->makeAd($this->seller, ['status' => AdStatus::ACTIVE->value, 'published_at' => now()]);
    Sanctum::actingAs($this->seller, ['*']);

    getJson("/api/v1/ads/{$ad->id}")->assertOk()->assertJsonPath('data.status_reason', null);
});

it('never shows the reason of a rejected ad to anyone but its owner', function (): void {
    $ad = $this->makeAd($this->seller, ['status' => AdStatus::PENDING->value]);
    rejectAs($this->staff, $ad->id, ['reason' => 'spam'])->assertSessionHasNoErrors();

    Sanctum::actingAs(User::factory()->create(), ['*']);
    getJson("/api/v1/ads/{$ad->id}")->assertNotFound();
});

it('requires a preset reason when staff reject a single ad', function (): void {
    $ad = $this->makeAd($this->seller, ['status' => AdStatus::PENDING->value]);

    rejectAs($this->staff, $ad->id, [])->assertSessionHasErrors('reason');
    rejectAs($this->staff, $ad->id, ['reason' => 'other'])->assertSessionHasErrors('reason_note');

    expect($ad->fresh()->status)->toBe(AdStatus::PENDING);
});

it('sends the seller the preset reason when staff reject a single ad', function (): void {
    Notification::fake();
    $ad = $this->makeAd($this->seller, ['status' => AdStatus::PENDING->value]);

    rejectAs($this->staff, $ad->id, ['reason' => 'wrong_category'])->assertSessionHasNoErrors();

    Notification::assertSentTo(
        $this->seller,
        AdRejectedNotification::class,
        fn ($n): bool => ($n->result->details['reason'] ?? null) === 'wrong_category',
    );
});
