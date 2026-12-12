<?php

declare(strict_types=1);

namespace App\Listeners\Messaging;

use App\Events\Offers\OfferAccepted;
use App\Events\Offers\OfferCountered;
use App\Events\Offers\OfferCreated;
use App\Events\Offers\OfferExpired;
use App\Events\Offers\OfferRejected;
use App\Events\Offers\OfferWithdrawn;
use App\Models\User;
use App\Notifications\Messaging\OfferInboxNotification;

/**
 * Writes the inbox row for the party an offer event is about: every offer
 * event already carries the user on the other side, so the actor is excluded
 * by construction. The notification itself is queued.
 */
class SendOfferInboxNotifications
{
    public function handle(
        OfferCreated|OfferCountered|OfferAccepted|OfferRejected|OfferWithdrawn|OfferExpired $event,
    ): void {
        User::query()->find($event->otherUserId)
            ?->notify(new OfferInboxNotification($event->offer, $event->broadcastAs()));
    }
}
