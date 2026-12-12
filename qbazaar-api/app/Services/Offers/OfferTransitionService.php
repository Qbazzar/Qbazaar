<?php

declare(strict_types=1);

namespace App\Services\Offers;

use App\Enums\DealReason;
use App\Enums\OfferStatus;
use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Events\Offers\OfferExpired;
use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Models\Ad;
use App\Models\Offer;
use App\Models\Order;
use App\Services\Deals\DealStageRecorder;
use Illuminate\Support\Facades\DB;

/**
 * The single place offer state changes happen.
 *
 * Every transition runs inside a transaction that locks the ad first and
 * the offer second. Locking the ad serialises everything that competes for
 * one listing (new offers, acceptances, the ad being sold or removed), and
 * the fixed ad → offer order keeps concurrent transitions deadlock free.
 * The offer is re-read under the lock, so a stale model loaded before the
 * request raced another one can never act on an outdated status.
 */
class OfferTransitionService
{
    /**
     * @template TResult
     *
     * @param callable(Ad): TResult $callback
     * @return TResult
     */
    public function withLockedAd(string $adId, callable $callback): mixed
    {
        return DB::transaction(fn (): mixed => $callback($this->lockAd($adId)));
    }

    /**
     * Locks the offer's ad and the offer, refusing when the offer is no
     * longer open. With `$replayAccepted` an offer that is already accepted
     * still reaches the callback, so a repeated accept can answer the same
     * success from inside the lock.
     *
     * @template TResult
     *
     * @param callable(Offer, Ad): TResult $callback
     * @return TResult
     */
    public function withLockedOffer(Offer $offer, callable $callback, bool $replayAccepted = false): mixed
    {
        return DB::transaction(function () use ($offer, $callback, $replayAccepted): mixed {
            $ad = $this->lockAd($offer->ad_id);

            /** @var Offer $locked */
            $locked = Offer::query()->whereKey($offer->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->isActive() && ! ($replayAccepted && $locked->status === OfferStatus::ACCEPTED)) {
                throw new DomainException(ErrorCode::OFFER_NOT_PENDING);
            }

            return $callback($locked, $ad);
        });
    }

    /**
     * An ad takes new offers and acceptances only while it is publicly
     * listed and no other offer on it has been accepted, nor another order
     * placed. An accepted offer whose order was cancelled no longer holds
     * the ad.
     */
    public function assertAdIsOpenForOffers(Ad $ad): void
    {
        if ($ad->trashed() || ! $ad->isPubliclyListed()) {
            throw new DomainException(ErrorCode::OFFER_AD_NOT_ACTIVE);
        }

        $alreadyAgreed = Offer::query()
            ->where('ad_id', $ad->id)
            ->where('status', OfferStatus::ACCEPTED->value)
            ->whereNotExists(fn ($cancelled) => $cancelled->select(DB::raw(1))
                ->from('orders')
                ->where('orders.source', OrderSource::OFFER->value)
                ->whereColumn('orders.source_id', 'offers.id')
                ->where('orders.status', OrderStatus::CANCELLED->value))
            ->exists()
            || Order::query()->where('ad_id', $ad->id)->active()->exists();

        if ($alreadyAgreed) {
            throw new DomainException(ErrorCode::OFFER_AD_ALREADY_AGREED);
        }
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function moveTo(Offer $offer, OfferStatus $next, array $attributes = []): void
    {
        if (! $offer->status->canTransitionTo($next)) {
            throw new DomainException(ErrorCode::OFFER_NOT_PENDING);
        }

        $attributes['status'] = $next;
        $timestampColumn = $next->timestampColumn();

        if ($timestampColumn !== null) {
            $attributes[$timestampColumn] = now();
        }

        $offer->forceFill($attributes)->save();
    }

    /**
     * Expires every open offer on the ad, except the one being accepted.
     * Callers must already hold the ad lock or be changing the ad itself.
     */
    public function expireOpenOffersOnAd(string $adId, ?string $exceptOfferId = null, DealReason $reason = DealReason::AD_UNAVAILABLE): void
    {
        DB::transaction(function () use ($adId, $exceptOfferId, $reason): void {
            $openOffers = Offer::query()
                ->where('ad_id', $adId)
                ->where('status', OfferStatus::PENDING->value)
                ->when($exceptOfferId !== null, fn ($query) => $query->whereKeyNot($exceptOfferId))
                ->lockForUpdate()
                ->get();

            $openOffers->each(fn (Offer $offer) => $this->expire($offer, $reason));
        });
    }

    /**
     * Expires the offer when its window has closed. Returns false when a
     * concurrent transition already moved it on.
     */
    public function expireIfDue(Offer $offer): bool
    {
        return DB::transaction(function () use ($offer): bool {
            /** @var Offer|null $locked */
            $locked = Offer::query()->whereKey($offer->getKey())->lockForUpdate()->first();

            if ($locked === null || $locked->status !== OfferStatus::PENDING || $locked->expires_at->isFuture()) {
                return false;
            }

            $this->expire($locked, DealReason::EXPIRED);

            return true;
        });
    }

    private function expire(Offer $offer, DealReason $reason): void
    {
        app(DealStageRecorder::class)->asPlatform($reason->value, fn () => $this->moveTo($offer, OfferStatus::EXPIRED));

        DB::afterCommit(fn () => OfferExpired::dispatch($offer, $offer->buyer_id));
    }

    private function lockAd(string $adId): Ad
    {
        /** @var Ad $ad */
        $ad = Ad::withTrashed()->whereKey($adId)->lockForUpdate()->firstOrFail();
        $ad->loadMissing('user');

        return $ad;
    }
}
