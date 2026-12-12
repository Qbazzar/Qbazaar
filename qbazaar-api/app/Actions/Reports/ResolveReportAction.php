<?php

declare(strict_types=1);

namespace App\Actions\Reports;

use App\Enums\CaseEventKind;
use App\Enums\ReportStatus;
use App\Models\Report;
use App\Models\User;
use App\Notifications\Reports\ReportResolvedNotification;
use App\Services\Moderation\ReportHistory;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Records a staff decision on a report, with the reason, and writes it to the
 * report's history. The reporter hears about it once, when the report first
 * reaches an outcome (actioned or dismissed); a "reviewed" mark is internal
 * and a later change of mind stays silent. A report escalated to a higher
 * role can only be decided by that role or above.
 */
class ResolveReportAction
{
    public function __construct(private readonly ReportHistory $history) {}

    public function execute(Report $report, ReportStatus $status, User $staff, string $reason): Report
    {
        [$resolved, $firstOutcome] = DB::transaction(function () use ($report, $status, $staff, $reason): array {
            /** @var Report $locked */
            $locked = Report::query()->lockForUpdate()->findOrFail($report->id);

            if (! $locked->isDecidableBy($staff)) {
                throw new AccessDeniedHttpException;
            }

            $previous = $locked->status;

            $locked->forceFill([
                'status' => $status,
                'reviewed_at' => now(),
                'reviewed_by' => $staff->id,
                'admin_notes' => $reason,
            ])->save();

            $this->history->record($locked, CaseEventKind::STATUS_CHANGED, $staff, $previous->value, $status->value, $reason);

            return [$locked, ! $previous->isOutcome() && $status->isOutcome()];
        });

        if ($firstOutcome && $resolved->reporter_id !== null) {
            DB::afterCommit(fn () => $resolved->reporter?->notify(new ReportResolvedNotification($resolved)));
        }

        return $resolved;
    }
}
