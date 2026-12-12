<?php

declare(strict_types=1);

namespace App\Services\Admin\Ads;

use App\Data\Admin\AdDeal\PaymentSummary;
use App\Enums\DealSubject;
use App\Enums\LedgerTransactionType as Flow;
use App\Models\DealStatusChange;
use App\Models\Order;
use App\Models\User;
use App\Services\Admin\TimelineEntry;
use App\Services\Deals\DealHistoryQueries;
use App\Services\Orders\OrderTransitionService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * One time-ordered list of what happened to a deal: the order's own stamps,
 * the ledger postings and (on the ad page) the ad's status moves, newest first.
 */
final class DealTimeline
{
    public const int LIMIT = 20;

    private const array LEDGER_TONES = [
        Flow::ESCROW_RELEASED->value => 'success',
        Flow::ORDER_PAYMENT_RECEIVED->value => 'success',
        Flow::REFUND->value => 'warning',
        Flow::COMMISSION_REFUNDED->value => 'warning',
        Flow::REVERSAL->value => 'danger',
    ];

    public function __construct(private readonly DealHistoryQueries $history) {}

    /**
     * @param Collection<int, TimelineEntry>|null $statusMoves the ad's status history, when the page has it
     * @return Collection<int, TimelineEntry>
     */
    public function build(Order $order, PaymentSummary $payment, ?Collection $statusMoves = null): Collection
    {
        $changes = $this->history->forOrder($order);
        $actors = $this->actorNames($changes);

        return $this->orderEvents($order, $changes, $actors)
            ->concat($this->historyEvents($order, $changes, $actors))
            ->concat($this->ledgerEvents($payment))
            ->concat($statusMoves ?? [])
            ->sortByDesc(fn (TimelineEntry $entry): int => $entry->at->getTimestamp())
            ->take(self::LIMIT)
            ->values();
    }

    /**
     * The order's own stamps, each credited to whoever made that move.
     *
     * @param Collection<int, DealStatusChange> $changes
     * @param array<string, string> $actors
     * @return Collection<int, TimelineEntry>
     */
    private function orderEvents(Order $order, Collection $changes, array $actors): Collection
    {
        $stamps = [
            ['created', $order->created_at, 'neutral'],
            ['awaiting_handover', $order->awaiting_handover_at, 'neutral'],
            ['handed_over', $order->handed_over_at, 'neutral'],
            ['completed', $order->completed_at, 'success'],
            ['cancelled', $order->cancelled_at, 'danger'],
            ['disputed', $order->disputed_at, 'warning'],
            ['dispute_resolved', $order->dispute_resolved_at, 'success'],
        ];

        return collect($stamps)
            ->filter(fn (array $stamp): bool => $stamp[1] !== null)
            ->map(fn (array $stamp): TimelineEntry => new TimelineEntry(
                title: (string) __('admin.deal.events.' . $stamp[0]),
                actor: $this->actorOf($changes, $stamp[0], $actors),
                at: $this->at($stamp[1]),
                tone: $stamp[2],
            ))
            ->values();
    }

    /**
     * What happened before the order (the request or offer: sent, accepted,
     * expired...) and the buyer's receipt confirmation, with who and why.
     *
     * @param Collection<int, DealStatusChange> $changes
     * @param array<string, string> $actors
     * @return Collection<int, TimelineEntry>
     */
    private function historyEvents(Order $order, Collection $changes, array $actors): Collection
    {
        return $changes
            ->filter(fn (DealStatusChange $change): bool => $change->subject_type !== DealSubject::ORDER
                || $change->to_status === OrderTransitionService::BUYER_RECEIVED)
            ->map(fn (DealStatusChange $change): TimelineEntry => new TimelineEntry(
                title: $this->historyTitle($change),
                actor: $this->actorName($change, $actors),
                at: $this->at($change->created_at),
                tone: in_array($change->to_status, ['rejected', 'expired', 'cancelled', 'withdrawn'], true) ? 'warning' : 'neutral',
            ))
            ->values();
    }

    private function historyTitle(DealStatusChange $change): string
    {
        $title = (string) __('admin.deal.history.' . $change->subject_type->value . '.' . ($change->from_status === null ? 'sent' : $change->to_status));

        return $change->reason === null ? $title : $title . ' (' . $this->reasonLabel($change->reason) . ')';
    }

    private function reasonLabel(string $reason): string
    {
        $key = 'admin.deal.reasons.' . $reason;
        $label = (string) __($key);

        return $label === $key ? $reason : $label;
    }

    /**
     * @param Collection<int, DealStatusChange> $changes
     * @param array<string, string> $actors
     */
    private function actorOf(Collection $changes, string $stage, array $actors): ?string
    {
        $change = $changes->first(fn (DealStatusChange $change): bool => $change->subject_type === DealSubject::ORDER
            && $change->to_status === $stage);

        return $change === null ? null : $this->actorName($change, $actors);
    }

    /**
     * @param array<string, string> $actors
     */
    private function actorName(DealStatusChange $change, array $actors): string
    {
        return $change->actor_id === null
            ? (string) __('admin.deal.history.system')
            : ($actors[$change->actor_id] ?? (string) __('admin.deal.history.unknown_user'));
    }

    /**
     * @param Collection<int, DealStatusChange> $changes
     * @return array<string, string>
     */
    private function actorNames(Collection $changes): array
    {
        $ids = $changes->pluck('actor_id')->filter()->unique()->all();

        return $ids === [] ? [] : User::query()->whereKey($ids)->pluck('full_name', 'id')->all();
    }

    /**
     * @return Collection<int, TimelineEntry>
     */
    private function ledgerEvents(PaymentSummary $payment): Collection
    {
        return collect($payment->lines)->map(fn ($line): TimelineEntry => new TimelineEntry(
            title: (string) __('admin.deal.ledger.' . $line->type->value),
            actor: $line->actor,
            at: $line->at,
            tone: self::LEDGER_TONES[$line->type->value] ?? 'neutral',
        ));
    }

    private function at(Carbon $time): CarbonImmutable
    {
        return CarbonImmutable::instance($time);
    }
}
