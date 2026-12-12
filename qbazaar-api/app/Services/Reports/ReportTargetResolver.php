<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\ReportTarget;
use App\Models\Ad;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Maps a `(ReportTarget, target_id)` tuple to a concrete model existence
 * lookup.
 *
 * Kept in its own class (rather than inline in the controller) because:
 *  - The Ad model is loaded via a dedicated query class in production; we
 *    don't want the report path to import the Ads sub-system directly.
 *  - The set of valid target types may grow (offer, review, …); adding a
 *    new case here is mechanical.
 *  - Unit tests can stub the resolver to exercise the controller's error
 *    paths without seeding every parent table.
 */
class ReportTargetResolver
{
    /**
     * @return bool true when the target row exists, false otherwise.
     */
    public function exists(ReportTarget $type, string $id): bool
    {
        return match ($type) {
            ReportTarget::AD => Ad::query()->whereKey($id)->exists(),
            ReportTarget::USER => User::query()->whereKey($id)->exists(),
            ReportTarget::CONVERSATION => Conversation::query()->whereKey($id)->exists(),
            ReportTarget::MESSAGE => Message::query()->whereKey($id)->exists(),
        };
    }

    /**
     * Whether `$reporter` may file a report on the target: it exists and, for
     * a conversation or a message, the reporter takes part in that conversation.
     * A stranger gets the same answer as for a missing target, so the report
     * form cannot be used to probe which conversations exist.
     */
    public function isReportableBy(User $reporter, ReportTarget $type, string $id): bool
    {
        return match ($type) {
            ReportTarget::CONVERSATION => $this->participates($reporter, Conversation::query()->whereKey($id)),
            ReportTarget::MESSAGE => $this->participates(
                $reporter,
                Conversation::query()->whereIn('id', Message::query()->whereKey($id)->select('conversation_id')),
            ),
            default => $this->exists($type, $id),
        };
    }

    /** @param Builder<Conversation> $conversation */
    private function participates(User $user, Builder $conversation): bool
    {
        return $conversation
            ->where(fn (Builder $query) => $query->where('buyer_id', $user->id)->orWhere('seller_id', $user->id))
            ->exists();
    }
}
