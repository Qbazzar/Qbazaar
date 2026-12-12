<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Deals;

use App\Models\DealStatusChange;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One step of an order's timeline as its two participants see it. The actor
 * is a role relative to the order, never a user id or name: `buyer`,
 * `seller`, `platform` (staff) or `system` (a sweep or the ad leaving the
 * market).
 *
 * @mixin DealStatusChange
 */
class DealStatusChangeResource extends JsonResource
{
    public function __construct(DealStatusChange $resource, private readonly Order $order)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'subject' => $this->subject_type->value,
            'from_status' => $this->from_status,
            'to_status' => $this->to_status,
            'actor_role' => $this->actorRole(),
            'reason' => $this->reason,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }

    private function actorRole(): string
    {
        return match (true) {
            $this->actor_id === null => 'system',
            $this->actor_id === $this->order->buyer_id => 'buyer',
            $this->actor_id === $this->order->seller_id => 'seller',
            default => 'platform',
        };
    }
}
