<?php

declare(strict_types=1);

namespace App\Notifications\Messaging;

use App\Models\Offer;
use App\Models\User;
use App\Notifications\Concerns\DeliversOnNotificationsQueue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * The inbox row for an offer change, so the party that has to act (or learn
 * the outcome) finds it in the bell even when the push never arrived. Inbox
 * only: the push is the chat push's job, the text is the push text.
 */
class OfferInboxNotification extends Notification implements ShouldQueue
{
    use DeliversOnNotificationsQueue, Queueable;

    public function __construct(
        public readonly Offer $offer,
        public readonly string $category,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(mixed $notifiable): array
    {
        return $notifiable instanceof User ? ['database'] : [];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(mixed $notifiable): array
    {
        return [
            ...(new OfferPushNotification($this->offer, $this->category))->toArray($notifiable),
            'icon' => 'tag',
        ];
    }
}
