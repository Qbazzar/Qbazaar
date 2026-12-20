<?php

declare(strict_types=1);

namespace App\Http\Controllers\Manage;

use App\Actions\Reports\ResolveReportAction;
use App\Enums\ReportCategory;
use App\Enums\ReportStatus;
use App\Enums\StaffRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Manage\Moderation\SanctionFromReportRequest;
use App\Models\Report;
use App\Models\User;
use App\Services\Admin\Reports\ReportDetailPanels;
use App\Services\Moderation\ReportSanctions;
use App\Services\Moderation\ReportWorkflow;
use App\Support\Admin\SearchTerm;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReportController extends Controller
{
    /** Every decision on a report carries a written reason: it is kept in the report's history. */
    private const array REASON_RULES = ['required', 'string', 'min:3', 'max:1000'];

    public function __construct(
        private readonly ResolveReportAction $resolveReport,
        private readonly ReportWorkflow $workflow,
    ) {}

    public function index(Request $request): View
    {
        $status = $request->string('status')->toString();
        $category = $request->string('category')->toString();
        $search = $request->string('q')->toString();
        $like = SearchTerm::from($search)?->contains();
        $assignee = $request->string('assignee')->toString();
        $escalated = $request->string('escalated')->toString();

        $reports = Report::query()
            ->with(['reporter:id,full_name,email', 'reviewer:id,full_name', 'assignee:id,full_name', 'reporter.avatarMedia', 'reviewer.avatarMedia'])
            ->when($assignee === 'none', fn ($query) => $query->whereNull('assigned_to'))
            ->when($assignee === 'me', fn ($query) => $query->where('assigned_to', $request->user()?->id))
            ->when(
                in_array($escalated, array_column(StaffRole::cases(), 'value'), true),
                fn ($query) => $query->where('escalated_to_role', $escalated),
            )
            ->when($escalated === 'any', fn ($query) => $query->whereNotNull('escalated_to_role'))
            ->when($escalated === 'no', fn ($query) => $query->whereNull('escalated_to_role'))
            ->when(
                in_array($status, array_column(ReportStatus::cases(), 'value'), true),
                fn ($query) => $query->where('status', $status),
            )
            ->when(
                in_array($category, array_column(ReportCategory::cases(), 'value'), true),
                fn ($query) => $query->where('category', $category),
            )
            ->when(
                $search !== '',
                fn ($query) => $query->where(function ($inner) use ($search, $like): void {
                    $inner->where('target_id', $search)
                        ->orWhere('id', $search)
                        ->orWhere('reference', strtoupper($search))
                        ->when($like !== null, fn ($match) => $match->orWhereHas('reporter', fn ($r) => $r->where('full_name', 'like', $like)));
                }),
            )
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.reports.index', [
            'reports' => $reports,
            'status' => $status,
            'category' => $category,
            'search' => $search,
            'assignee' => $assignee,
            'escalated' => $escalated,
            'statuses' => ReportStatus::cases(),
            'categories' => ReportCategory::cases(),
        ]);
    }

    public function show(#[CurrentUser] User $viewer, Report $report, ReportDetailPanels $panels): View
    {
        return view('admin.reports.show', $panels->forShow($report, $viewer));
    }

    public function resolve(Request $request, Report $report): RedirectResponse
    {
        $this->transition($report, ReportStatus::REVIEWED, $this->reasonOf($request));

        return back()->with('status', __('admin.flash.report_resolved'));
    }

    public function dismiss(Request $request, Report $report): RedirectResponse
    {
        $this->transition($report, ReportStatus::DISMISSED, $this->reasonOf($request));

        return back()->with('status', __('admin.flash.report_dismissed'));
    }

    public function action(Request $request, Report $report): RedirectResponse
    {
        $data = $request->validate([
            'admin_notes' => ['required', 'string', 'max:1000'],
        ]);

        $this->transition($report, ReportStatus::ACTIONED, $data['admin_notes']);

        return back()->with('status', __('admin.flash.report_actioned'));
    }

    /** Bulk-dismiss the selected pending reports. */
    public function bulkDismiss(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:' . (int) config('qbazaar.admin.bulk_action_max')],
            'ids.*' => ['string'],
            'reason' => self::REASON_RULES,
        ]);

        /** @var User $staff */
        $staff = auth()->user();
        $pending = Report::whereIn('id', $data['ids'])->where('status', ReportStatus::PENDING->value)->get();
        $decidable = $pending->filter(fn (Report $report): bool => $report->isDecidableBy($staff));

        // Reports escalated above the caller are left alone; the rest are still dismissed.
        $decidable->each(fn (Report $report) => $this->transition($report, ReportStatus::DISMISSED, $data['reason']));

        $skipped = count($data['ids']) - $decidable->count();

        return back()->with('status', __('admin.flash.reports_dismissed', ['count' => $decidable->count(), 'skipped' => $skipped]));
    }

    /**
     * Sanction the report's target (suspend or remove the ad, suspend the
     * account) with a reason, and close the report as actioned, in one step.
     */
    public function sanction(
        SanctionFromReportRequest $request,
        #[CurrentUser]
        User $actor,
        Report $report,
        ReportSanctions $sanctions,
    ): RedirectResponse {
        $action = $request->action();
        $sanctions->apply($actor, $report, $action, $request->sanction());

        return redirect()
            ->route('admin.reports.show', $report)
            ->with('status', __('admin.moderation.flash.report_sanctioned', ['action' => $action->label()]));
    }

    /** Hand the report to a staff member (the caller when none is named). */
    public function assign(Request $request, #[CurrentUser] User $actor, Report $report): RedirectResponse
    {
        $data = $request->validate(['assignee_id' => ['nullable', 'string', 'exists:users,id']]);
        $assignee = isset($data['assignee_id']) ? User::query()->whereKey($data['assignee_id'])->firstOrFail() : $actor;

        $this->workflow->assign($report, $actor, $assignee);

        return back()->with('status', __('admin.flash.report_assigned'));
    }

    public function unassign(#[CurrentUser] User $actor, Report $report): RedirectResponse
    {
        $this->workflow->unassign($report, $actor);

        return back()->with('status', __('admin.flash.report_unassigned'));
    }

    /** Move the report to the queue of a higher role, with the reason. */
    public function escalate(Request $request, #[CurrentUser] User $actor, Report $report): RedirectResponse
    {
        $data = $request->validate([
            'role' => ['required', 'string', 'in:' . implode(',', StaffRole::names())],
            'reason' => self::REASON_RULES,
        ]);

        $this->workflow->escalate($report, $actor, StaffRole::from($data['role']), $data['reason']);

        return back()->with('status', __('admin.flash.report_escalated'));
    }

    private function reasonOf(Request $request): string
    {
        return $request->validate(['reason' => self::REASON_RULES])['reason'];
    }

    private function transition(Report $report, ReportStatus $status, string $notes): void
    {
        /** @var User $staff */
        $staff = auth()->user();

        $this->resolveReport->execute($report, $status, $staff, $notes);
    }
}
