<?php

declare(strict_types=1);

use App\Enums\CaseEventKind;
use App\Enums\ReportStatus;
use App\Models\Report;
use App\Models\ReportEvent;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withoutVite();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->moderator = User::factory()->create()->assignRole('moderator');
    $this->otherModerator = User::factory()->create()->assignRole('moderator');
    $this->admin = User::factory()->create()->assignRole('super_admin');
    $this->support = User::factory()->create()->assignRole('support');
    $this->report = Report::factory()->create();
});

it('refuses to dismiss a report without a reason', function (): void {
    actingAs($this->moderator)->post(route('admin.reports.dismiss', $this->report))->assertSessionHasErrors('reason');

    expect($this->report->fresh()->status)->toBe(ReportStatus::PENDING);
});

it('refuses to mark a report reviewed without a reason', function (): void {
    actingAs($this->moderator)->post(route('admin.reports.resolve', $this->report))->assertSessionHasErrors('reason');

    expect($this->report->fresh()->status)->toBe(ReportStatus::PENDING);
});

it('refuses a bulk dismiss without a reason and leaves every report pending', function (): void {
    $reports = Report::factory()->count(2)->create();

    actingAs($this->moderator)->post(route('admin.reports.bulk-dismiss'), ['ids' => $reports->pluck('id')->all()])
        ->assertSessionHasErrors('reason');

    expect(Report::query()->where('status', ReportStatus::PENDING->value)->count())->toBe(3);
});

it('writes who dismissed a report, from what to what and why, to its history', function (): void {
    actingAs($this->moderator)->post(route('admin.reports.dismiss', $this->report), ['reason' => 'Normal ad, no violation'])->assertRedirect();

    $event = ReportEvent::query()->where('report_id', $this->report->id)->sole();

    expect($event->kind)->toBe(CaseEventKind::STATUS_CHANGED)
        ->and($event->from_value)->toBe('pending')
        ->and($event->to_value)->toBe('dismissed')
        ->and($event->actor_id)->toBe($this->moderator->id)
        ->and($event->reason)->toBe('Normal ad, no violation');
});

it('records every bulk-dismissed report in its own history with the shared reason', function (): void {
    $reports = Report::factory()->count(2)->create();

    actingAs($this->moderator)->post(route('admin.reports.bulk-dismiss'), ['ids' => $reports->pluck('id')->all(), 'reason' => 'Duplicate noise'])->assertRedirect();

    expect(ReportEvent::query()->whereIn('report_id', $reports->pluck('id'))->where('reason', 'Duplicate noise')->count())->toBe(2);
});

it('keeps the reason of a decision in the audit log', function (): void {
    actingAs($this->moderator)->post(route('admin.reports.resolve', $this->report), ['reason' => 'Checked with the seller'])->assertRedirect();

    $entry = Activity::query()->where('event', 'admin.reports.resolve')->latest('id')->firstOrFail();

    expect($entry->causer_id)->toBe($this->moderator->id)
        ->and(json_encode($entry->properties))->toContain('Checked with the seller');
});

it('shows staff the history of status changes, with the reason, on the report page', function (): void {
    actingAs($this->moderator)->post(route('admin.reports.dismiss', $this->report), ['reason' => 'Reason shown on page'])->assertRedirect();

    actingAs($this->admin)->get(route('admin.reports.show', $this->report))
        ->assertOk()
        ->assertSee('id="report-decisions-title"', false)
        ->assertSee('Reason shown on page');
});

it('assigns a report to a staff member and releases it, tracking both', function (): void {
    actingAs($this->moderator)->post(route('admin.reports.assign', $this->report))->assertRedirect();
    expect($this->report->fresh()->assigned_to)->toBe($this->moderator->id);

    actingAs($this->admin)->post(route('admin.reports.assign', $this->report), ['assignee_id' => $this->otherModerator->id])->assertRedirect();
    expect($this->report->fresh()->assigned_to)->toBe($this->otherModerator->id);

    actingAs($this->otherModerator)->post(route('admin.reports.unassign', $this->report))->assertRedirect();
    expect($this->report->fresh()->assigned_to)->toBeNull()
        ->and(ReportEvent::query()->where('report_id', $this->report->id)->pluck('kind')->map->value->all())
        ->toBe(['assigned', 'assigned', 'unassigned']);
});

it('refuses to assign a report to staff who cannot act on reports', function (): void {
    actingAs($this->moderator)->post(route('admin.reports.assign', $this->report), ['assignee_id' => $this->support->id])->assertSessionHas('error');

    expect($this->report->fresh()->assigned_to)->toBeNull();
});

it('lets support staff read reports but not assign, escalate or decide them', function (): void {
    actingAs($this->support)->get(route('admin.reports.show', $this->report))->assertOk();
    actingAs($this->support)->post(route('admin.reports.assign', $this->report))->assertForbidden();
    actingAs($this->support)->post(route('admin.reports.escalate', $this->report), ['role' => 'super_admin', 'reason' => 'Needs a decision'])->assertForbidden();
    actingAs($this->support)->post(route('admin.reports.dismiss', $this->report), ['reason' => 'Nope nope'])->assertForbidden();
});

it('lets a moderator escalate a report to the super admin queue with a reason', function (): void {
    actingAs($this->moderator)->post(route('admin.reports.assign', $this->report))->assertRedirect();
    actingAs($this->moderator)->post(route('admin.reports.escalate', $this->report), ['role' => 'super_admin', 'reason' => 'Involves a company account'])->assertRedirect();

    $report = $this->report->fresh();
    $event = ReportEvent::query()->where('report_id', $report->id)->where('kind', 'escalated')->sole();

    expect($report->escalated_to_role)->toBe('super_admin')
        ->and($report->escalated_at)->not->toBeNull()
        ->and($report->assigned_to)->toBeNull()
        ->and($event->to_value)->toBe('super_admin')
        ->and($event->reason)->toBe('Involves a company account')
        ->and($event->actor_id)->toBe($this->moderator->id);
});

it('refuses an escalation without a reason, sideways or downwards', function (): void {
    actingAs($this->moderator)->post(route('admin.reports.escalate', $this->report), ['role' => 'super_admin'])->assertSessionHasErrors('reason');
    actingAs($this->moderator)->post(route('admin.reports.escalate', $this->report), ['role' => 'moderator', 'reason' => 'Same level'])->assertForbidden();
    actingAs($this->admin)->post(route('admin.reports.escalate', $this->report), ['role' => 'moderator', 'reason' => 'Going down'])->assertForbidden();

    expect($this->report->fresh()->escalated_to_role)->toBeNull();
});

it('keeps a decision on an escalated report with the role it was escalated to', function (): void {
    actingAs($this->moderator)->post(route('admin.reports.escalate', $this->report), ['role' => 'super_admin', 'reason' => 'Too sensitive'])->assertRedirect();

    actingAs($this->otherModerator)->post(route('admin.reports.dismiss', $this->report), ['reason' => 'I would dismiss it'])->assertForbidden();
    expect($this->report->fresh()->status)->toBe(ReportStatus::PENDING);

    actingAs($this->admin)->post(route('admin.reports.dismiss', $this->report), ['reason' => 'Checked, nothing wrong'])->assertRedirect();
    expect($this->report->fresh()->status)->toBe(ReportStatus::DISMISSED);
});

it('does not assign an escalated report to a moderator', function (): void {
    actingAs($this->moderator)->post(route('admin.reports.escalate', $this->report), ['role' => 'super_admin', 'reason' => 'Too sensitive'])->assertRedirect();

    actingAs($this->admin)->post(route('admin.reports.assign', $this->report), ['assignee_id' => $this->otherModerator->id])->assertSessionHas('error');
});

it('filters the reports list by assignee and by escalation', function (): void {
    $mine = Report::factory()->create(['assigned_to' => $this->moderator->id]);
    $escalated = Report::factory()->create(['escalated_to_role' => 'super_admin', 'escalated_at' => now()]);

    $page = fn (array $query): string => actingAs($this->moderator)->get(route('admin.reports.index', $query))->assertOk()->getContent();

    expect($page(['assignee' => 'me']))->toContain($mine->id)->not->toContain($escalated->id)->not->toContain($this->report->id)
        ->and($page(['assignee' => 'none']))->toContain($escalated->id)->toContain($this->report->id)->not->toContain($mine->id)
        ->and($page(['escalated' => 'super_admin']))->toContain($escalated->id)->not->toContain($mine->id)
        ->and($page(['escalated' => 'no']))->toContain($mine->id)->not->toContain($escalated->id);
});

it('finds a report by the reference the reporter quotes', function (): void {
    $other = Report::factory()->create();

    $html = actingAs($this->moderator)->get(route('admin.reports.index', ['q' => strtolower($this->report->reference)]))->assertOk()->getContent();

    expect($html)->toContain($this->report->id)->not->toContain($other->id);
});

it('dismisses the reports a moderator may decide in a bulk dismiss and skips one escalated above them, saying how many', function (): void {
    $open = Report::factory()->count(2)->create();
    $escalated = Report::factory()->create(['escalated_to_role' => 'super_admin', 'escalated_at' => now()]);
    $ids = $open->pluck('id')->push($escalated->id)->all();

    actingAs($this->moderator)->post(route('admin.reports.bulk-dismiss'), ['ids' => $ids, 'reason' => 'Duplicate noise'])
        ->assertRedirect()
        ->assertSessionHas('status', __('admin.flash.reports_dismissed', ['count' => 2, 'skipped' => 1]));

    expect(Report::query()->whereIn('id', $open->pluck('id'))->where('status', ReportStatus::DISMISSED->value)->count())->toBe(2)
        ->and($escalated->fresh()->status)->toBe(ReportStatus::PENDING);
});

it('does not let a moderator release or reassign a report escalated to the super admin queue', function (): void {
    $escalated = Report::factory()->create([
        'escalated_to_role' => 'super_admin',
        'escalated_at' => now(),
        'assigned_to' => $this->admin->id,
    ]);

    actingAs($this->moderator)->post(route('admin.reports.unassign', $escalated))->assertForbidden();
    actingAs($this->moderator)->post(route('admin.reports.assign', $escalated), ['assignee_id' => $this->moderator->id])->assertForbidden();

    expect($escalated->fresh()->assigned_to)->toBe($this->admin->id);
});

it('writes assigning, releasing and escalating a report to the admin audit log, with the reason', function (): void {
    actingAs($this->moderator)->post(route('admin.reports.assign', $this->report))->assertRedirect();
    actingAs($this->moderator)->post(route('admin.reports.unassign', $this->report))->assertRedirect();
    actingAs($this->moderator)->post(route('admin.reports.escalate', $this->report), ['role' => 'super_admin', 'reason' => 'Needs the owner'])->assertRedirect();

    $events = Activity::query()->where('causer_id', $this->moderator->id)->pluck('event')->all();

    expect($events)->toContain('admin.reports.assign', 'admin.reports.unassign', 'admin.reports.escalate')
        ->and(json_encode(Activity::query()->where('event', 'admin.reports.escalate')->firstOrFail()->properties))->toContain('Needs the owner');
});

it('keeps the earlier admin notes when a decision is made, the reason living in the history', function (): void {
    $this->report->forceFill(['admin_notes' => 'Seen twice before'])->save();

    actingAs($this->moderator)->post(route('admin.reports.dismiss', $this->report), ['reason' => 'No violation here'])->assertRedirect();

    expect($this->report->fresh()->admin_notes)->toBe('Seen twice before')
        ->and(ReportEvent::query()->where('report_id', $this->report->id)->where('reason', 'No violation here')->exists())->toBeTrue();
});
