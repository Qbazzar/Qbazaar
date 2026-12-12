<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Reports;

use App\Models\Report;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public Report payload.
 *
 * Admin-only fields (reviewed_by / admin_notes / assignee / escalation) are
 * intentionally omitted — even the reporter doesn't see them, only the
 * admin panel does. `closed_at` is when staff reached a final outcome (actioned or dismissed);
 * a "reviewed" mark is internal triage and shows nothing.
 *
 * @mixin Report
 */
class ReportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'target_type' => $this->target_type->value,
            'target_id' => $this->target_id,
            'category' => $this->category->value,
            'category_label' => $this->category->label(),
            'description' => $this->description,
            'status' => $this->status->value,
            'status_label' => (string) __('reports.status.' . $this->status->value),
            // What the reporter is told: the outcome once staff acted or dismissed, never who or why.
            'outcome' => $this->status->isOutcome() ? $this->status->value : null,
            'closed_at' => $this->status->isOutcome() ? $this->reviewed_at?->toIso8601String() : null,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
