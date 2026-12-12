<?php

declare(strict_types=1);

namespace App\Actions\Support;

use App\Enums\CaseEventKind;
use App\Enums\SupportTicketStatus;
use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\Support\SupportTicketHistory;
use Illuminate\Support\Facades\DB;

/**
 * Staff move a ticket to any status by hand, including reopening a closed
 * one; only replies follow the automatic workflow. Resolving or closing
 * needs a written reason, and every change is written to the ticket's history.
 */
class ChangeTicketStatusAction
{
    public function __construct(private readonly SupportTicketHistory $history) {}

    public function __invoke(SupportTicket $ticket, SupportTicketStatus $status, ?User $actor = null, ?string $reason = null): SupportTicket
    {
        $reason = $reason === null ? null : trim($reason);

        if ($status->isTerminal() && ($reason === null || $reason === '')) {
            throw new DomainException(ErrorCode::VALIDATION_FAILED, (string) __('admin.support.errors.close_reason_required'));
        }

        DB::transaction(function () use ($ticket, $status, $actor, $reason): void {
            $locked = SupportTicket::query()->lockForUpdate()->findOrFail($ticket->id);
            $previous = $locked->status;
            $locked->forceFill(['status' => $status])->save();
            $ticket->setRawAttributes($locked->getAttributes(), true);

            if ($previous !== $status) {
                $this->history->record($locked, CaseEventKind::STATUS_CHANGED, $actor, $previous->value, $status->value, $reason);
            }
        });

        return $ticket;
    }
}
