<?php

declare(strict_types=1);

namespace App\Services\Moderation;

use App\Enums\CaseEventKind;
use App\Enums\ReportStatus;
use App\Enums\StaffRole;
use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Models\Report;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * The working state of the report queue: who a report is assigned to and which
 * role's queue it was escalated to. Every move is written to the report's
 * history in the same transaction. Only staff who may act on reports take
 * part; a report can be escalated upwards only (to a role of a higher rank
 * than the escalating staff member's own), and once escalated it can only be
 * assigned to, or decided by, that role or above.
 */
class ReportWorkflow
{
    public function __construct(private readonly ReportHistory $history) {}

    public function assign(Report $report, User $actor, User $assignee, ?string $reason = null): Report
    {
        $this->ensureCanAct($actor);

        return $this->openReport($report, function (Report $locked) use ($actor, $assignee, $reason): Report {
            $this->ensureWithinReach($locked, $actor);

            if (! $assignee->can('reports.action') || ! $locked->isDecidableBy($assignee)) {
                throw new DomainException(ErrorCode::VALIDATION_FAILED, (string) __('admin.report.errors.assignee_cannot_act'));
            }

            $previous = $locked->assigned_to;
            $locked->forceFill(['assigned_to' => $assignee->id])->save();
            $this->history->record($locked, CaseEventKind::ASSIGNED, $actor, $previous, $assignee->id, $reason);

            return $locked;
        });
    }

    public function unassign(Report $report, User $actor, ?string $reason = null): Report
    {
        $this->ensureCanAct($actor);

        return $this->openReport($report, function (Report $locked) use ($actor, $reason): Report {
            $this->ensureWithinReach($locked, $actor);

            if ($locked->assigned_to === null) {
                return $locked;
            }

            $previous = $locked->assigned_to;
            $locked->forceFill(['assigned_to' => null])->save();
            $this->history->record($locked, CaseEventKind::UNASSIGNED, $actor, $previous, null, $reason);

            return $locked;
        });
    }

    /** Hands the report to the queue of a higher role; the current assignee is released. */
    public function escalate(Report $report, User $actor, StaffRole $to, string $reason): Report
    {
        $this->ensureCanAct($actor);

        if ($to->rank() <= StaffRole::rankOf($actor)) {
            throw new AccessDeniedHttpException;
        }

        return $this->openReport($report, function (Report $locked) use ($actor, $to, $reason): Report {
            $this->ensureWithinReach($locked, $actor);

            $from = $locked->escalated_to_role;

            if ($from !== null && (StaffRole::tryFrom($from)?->rank() ?? 0) >= $to->rank()) {
                throw new DomainException(ErrorCode::VALIDATION_FAILED, (string) __('admin.report.errors.already_escalated'));
            }

            $locked->forceFill([
                'escalated_to_role' => $to->value,
                'escalated_at' => now(),
                'assigned_to' => null,
            ])->save();
            $this->history->record($locked, CaseEventKind::ESCALATED, $actor, $from, $to->value, $reason);

            return $locked;
        });
    }

    /**
     * Roles the staff member can escalate to: those ranked above their own.
     *
     * @return list<StaffRole>
     */
    public function escalationTargets(User $staff): array
    {
        $rank = StaffRole::rankOf($staff);

        return array_values(array_filter(StaffRole::cases(), fn (StaffRole $role): bool => $role->rank() > $rank));
    }

    /** A report escalated above the actor's rank is out of their hands: they cannot release, reassign or re-escalate it. */
    private function ensureWithinReach(Report $report, User $actor): void
    {
        if (! $report->isDecidableBy($actor)) {
            throw new AccessDeniedHttpException;
        }
    }

    private function ensureCanAct(User $actor): void
    {
        if (! $actor->can('reports.action')) {
            throw new AccessDeniedHttpException;
        }
    }

    /**
     * @param callable(Report): Report $change
     */
    private function openReport(Report $report, callable $change): Report
    {
        return DB::transaction(function () use ($report, $change): Report {
            /** @var Report $locked */
            $locked = Report::query()->lockForUpdate()->findOrFail($report->id);

            if ($locked->status !== ReportStatus::PENDING) {
                throw new DomainException(ErrorCode::VALIDATION_FAILED, (string) __('admin.report.errors.closed'));
            }

            return $change($locked);
        });
    }
}
