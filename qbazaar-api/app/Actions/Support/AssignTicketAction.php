<?php

declare(strict_types=1);

namespace App\Actions\Support;

use App\Enums\CaseEventKind;
use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\Support\SupportTicketHistory;
use Illuminate\Support\Facades\DB;

/**
 * Hands a ticket to a staff member, or releases it (null assignee). The
 * previous assignee is kept in the ticket's history, so a reassignment is
 * traceable. Only staff who can reply to tickets can hold one.
 */
class AssignTicketAction
{
    public function __construct(private readonly SupportTicketHistory $history) {}

    public function __invoke(SupportTicket $ticket, User $actor, ?User $assignee): SupportTicket
    {
        if ($assignee !== null && ! $assignee->can('support.reply')) {
            throw new DomainException(ErrorCode::VALIDATION_FAILED, (string) __('admin.support.errors.assignee_cannot_reply'));
        }

        DB::transaction(function () use ($ticket, $actor, $assignee): void {
            $previous = $ticket->assigned_to;

            if ($previous === $assignee?->id) {
                return;
            }

            $ticket->forceFill(['assigned_to' => $assignee?->id])->save();
            $this->history->record(
                $ticket,
                $assignee === null ? CaseEventKind::UNASSIGNED : CaseEventKind::ASSIGNED,
                $actor,
                $previous,
                $assignee?->id,
            );
        });

        return $ticket;
    }
}
