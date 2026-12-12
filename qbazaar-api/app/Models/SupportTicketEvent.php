<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CaseEventKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One row of a support ticket's history: a status change, an assignment or an
 * escalation, with who did it and why. Rows are only ever appended.
 *
 * @property int $id
 * @property string $support_ticket_id
 * @property CaseEventKind $kind
 * @property string|null $from_value
 * @property string|null $to_value
 * @property string|null $actor_id
 * @property string|null $reason
 * @property Carbon $created_at
 * @property User|null $actor
 */
class SupportTicketEvent extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'support_ticket_events';

    /** @var list<string> */
    protected $fillable = ['support_ticket_id', 'kind', 'from_value', 'to_value', 'actor_id', 'reason'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['kind' => CaseEventKind::class];
    }

    /** @return BelongsTo<SupportTicket, $this> */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'support_ticket_id');
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
