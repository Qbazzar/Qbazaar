<?php

declare(strict_types=1);

namespace App\Services\Moderation;

use App\Enums\CaseEventKind;
use App\Models\Report;
use App\Models\ReportEvent;
use App\Models\User;

/** Appends the history rows of a report; the only writer of `report_events`. */
class ReportHistory
{
    public function record(
        Report $report,
        CaseEventKind $kind,
        ?User $actor,
        ?string $from = null,
        ?string $to = null,
        ?string $reason = null,
    ): ReportEvent {
        return ReportEvent::query()->create([
            'report_id' => $report->id,
            'kind' => $kind->value,
            'from_value' => $from,
            'to_value' => $to,
            'actor_id' => $actor?->id,
            'reason' => $reason,
        ]);
    }
}
