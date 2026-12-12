<?php

declare(strict_types=1);

use App\Enums\ReportCategory;
use App\Enums\ReportStatus;
use App\Enums\ReportTarget;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

use Tests\Concerns\CreatesAds;

uses(RefreshDatabase::class, CreatesAds::class);

beforeEach(function (): void {
    $this->seedReferenceData();
    $this->reporter = User::factory()->create();
    $this->stranger = User::factory()->create();
    $this->target = User::factory()->create();
});

it('gives the reporter a readable reference when a report is filed', function (): void {
    Sanctum::actingAs($this->reporter, ['*']);

    $response = postJson('/api/v1/reports', [
        'target_type' => ReportTarget::USER->value,
        'target_id' => $this->target->id,
        'category' => ReportCategory::SPAM->value,
    ])->assertCreated();

    $report = Report::query()->sole();

    expect($response->json('data.reference'))->toMatch('/^R-[0-9A-Z]{8}$/')
        ->and($response->json('data.reference'))->toBe($report->reference);
});

it('lists only the reports the signed-in user filed', function (): void {
    Report::factory()->count(2)->create(['reporter_id' => $this->reporter->id]);
    Report::factory()->create(['reporter_id' => $this->stranger->id]);

    Sanctum::actingAs($this->reporter, ['*']);

    $ids = collect(getJson('/api/v1/account/reports')->assertOk()->json('data'))->pluck('id');

    expect($ids)->toHaveCount(2)
        ->and(Report::query()->where('reporter_id', $this->stranger->id)->pluck('id')->intersect($ids))->toBeEmpty();
});

it('shows a reporter the status and outcome of their report without staff notes', function (): void {
    $report = Report::factory()->create([
        'reporter_id' => $this->reporter->id,
        'status' => ReportStatus::ACTIONED->value,
        'reviewed_at' => now(),
        'admin_notes' => 'Internal: seller is a repeat offender',
    ]);

    Sanctum::actingAs($this->reporter, ['*']);

    getJson("/api/v1/account/reports/{$report->id}")
        ->assertOk()
        ->assertJsonPath('data.reference', $report->reference)
        ->assertJsonPath('data.status', 'actioned')
        ->assertJsonPath('data.outcome', 'actioned')
        ->assertJsonMissingPath('data.admin_notes')
        ->assertJsonMissingPath('data.reviewed_by');
});

it('shows no closing time until the report has a final outcome', function (ReportStatus $status, bool $closed): void {
    $report = Report::factory()->create(['reporter_id' => $this->reporter->id, 'status' => $status->value, 'reviewed_at' => now()]);

    Sanctum::actingAs($this->reporter, ['*']);

    $closedAt = getJson("/api/v1/account/reports/{$report->id}")->assertOk()->json('data.closed_at');

    expect($closedAt !== null)->toBe($closed);
})->with([
    'still pending' => [ReportStatus::PENDING, false],
    'only marked reviewed by staff' => [ReportStatus::REVIEWED, false],
    'actioned' => [ReportStatus::ACTIONED, true],
    'dismissed' => [ReportStatus::DISMISSED, true],
]);

it('gives a reference to a report the previous release saved without one, on first read and on save', function (): void {
    $report = Report::factory()->create(['reporter_id' => $this->reporter->id]);
    DB::table('reports')->where('id', $report->id)->update(['reference' => null]);

    Sanctum::actingAs($this->reporter, ['*']);
    getJson("/api/v1/account/reports/{$report->id}")->assertOk()->assertJsonPath('data.reference', Report::referenceFor($report->id));

    $report->fresh()->forceFill(['description' => 'More detail'])->save();

    expect(DB::table('reports')->where('id', $report->id)->value('reference'))->toBe(Report::referenceFor($report->id));
});

it('does not let one user open another user\'s report', function (): void {
    $report = Report::factory()->create(['reporter_id' => $this->reporter->id]);

    Sanctum::actingAs($this->stranger, ['*']);

    getJson("/api/v1/account/reports/{$report->id}")
        ->assertNotFound()
        ->assertJsonPath('error.code', 'REPORT_004');
});

it('keeps the reports list closed to guests', function (): void {
    getJson('/api/v1/account/reports')->assertUnauthorized();
});

it('does not let a user who is not in a conversation report it or its messages', function (): void {
    $conversation = Conversation::factory()->create();
    $message = Message::factory()->create(['conversation_id' => $conversation->id]);

    Sanctum::actingAs($this->stranger, ['*']);

    foreach ([[ReportTarget::CONVERSATION, $conversation->id], [ReportTarget::MESSAGE, $message->id]] as [$type, $id]) {
        postJson('/api/v1/reports', ['target_type' => $type->value, 'target_id' => $id, 'category' => ReportCategory::SPAM->value])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'REPORT_003');
    }

    expect(Report::query()->count())->toBe(0);
});

it('lets a participant report the conversation and its messages', function (): void {
    $conversation = Conversation::factory()->create();
    $message = Message::factory()->create(['conversation_id' => $conversation->id]);

    Sanctum::actingAs(User::query()->findOrFail($conversation->buyer_id), ['*']);

    postJson('/api/v1/reports', ['target_type' => 'conversation', 'target_id' => $conversation->id, 'category' => 'spam'])->assertCreated();
    postJson('/api/v1/reports', ['target_type' => 'message', 'target_id' => $message->id, 'category' => 'spam'])->assertCreated();
});
