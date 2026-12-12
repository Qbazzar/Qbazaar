<?php

declare(strict_types=1);

namespace App\Services\Deals;

use App\Models\Concerns\RecordsStatusHistory;
use App\Models\DealStatusChange;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * The one writer of the deal status history.
 *
 * The actor is the signed-in user unless a caller says otherwise: platform
 * work that runs inside a user's request (an ad sold closes its open offers)
 * wraps itself in {@see self::asPlatform()} so it is not blamed on that user,
 * and queued sweeps have nobody signed in, which also means the platform.
 */
class DealStageRecorder
{
    private bool $platformActing = false;

    private ?string $platformReason = null;

    /**
     * @param Model&RecordsStatusHistory $subject
     */
    public function record(Model $subject, ?string $from, string $to, ?string $reason = null): void
    {
        DealStatusChange::query()->create([
            'subject_type' => $subject->dealSubject(),
            'subject_id' => $subject->getKey(),
            'from_status' => $from,
            'to_status' => $to,
            'actor_id' => $this->actorId(),
            'reason' => $reason ?? $this->platformReason ?? $subject->historyReason(),
        ]);
    }

    /**
     * Runs the callback with every move it causes recorded as the platform's.
     *
     * @template TResult
     *
     * @param Closure(): TResult $callback
     * @return TResult
     */
    public function asPlatform(?string $reason, Closure $callback): mixed
    {
        $previous = [$this->platformActing, $this->platformReason];
        $this->platformActing = true;
        $this->platformReason = $reason;

        try {
            return $callback();
        } finally {
            [$this->platformActing, $this->platformReason] = $previous;
        }
    }

    private function actorId(): ?string
    {
        if ($this->platformActing) {
            return null;
        }

        // The API authenticates per route guard, so the request's user is the
        // reliable source; the default guard covers web sessions and tests.
        $id = request()->user()?->getAuthIdentifier() ?? Auth::id();

        return $id === null ? null : (string) $id;
    }
}
