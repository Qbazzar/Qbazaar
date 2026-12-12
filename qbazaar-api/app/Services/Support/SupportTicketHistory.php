<?php

declare(strict_types=1);

namespace App\Services\Support;

use App\Enums\CaseEventKind;
use App\Models\SupportTicket;
use App\Models\SupportTicketEvent;
use App\Models\User;

/** Appends the history rows of a support ticket; the only writer of `support_ticket_events`. */
class SupportTicketHistory
{
    public function record(
        SupportTicket $ticket,
        CaseEventKind $kind,
        ?User $actor,
        ?string $from = null,
        ?string $to = null,
        ?string $reason = null,
    ): SupportTicketEvent {
        return SupportTicketEvent::query()->create([
            'support_ticket_id' => $ticket->id,
            'kind' => $kind->value,
            'from_value' => $from,
            'to_value' => $to,
            'actor_id' => $actor?->id,
            'reason' => $reason,
        ]);
    }
}
