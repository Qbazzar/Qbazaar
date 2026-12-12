<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Ad;
use App\Models\PurchaseRequest;
use App\Models\User;

/**
 * The buyer edits or cancels their request, the seller accepts or rejects
 * it. Whether it is still pending is checked under the lock in the actions.
 */
class PurchaseRequestPolicy
{
    public function __construct(private readonly AdPolicy $ads) {}

    /**
     * Anyone who can see the ad may ask to buy it. The seller is let through
     * so the action answers with its own PURCHASE_005 instead of a bare 403.
     */
    public function create(User $user, Ad $ad): bool
    {
        return $user->id === $ad->user_id || $this->ads->view($user, $ad);
    }

    public function update(User $user, PurchaseRequest $request): bool
    {
        return $user->id === $request->buyer_id;
    }

    public function cancel(User $user, PurchaseRequest $request): bool
    {
        return $user->id === $request->buyer_id;
    }

    public function accept(User $user, PurchaseRequest $request): bool
    {
        return $user->id === $request->seller_id;
    }

    public function reject(User $user, PurchaseRequest $request): bool
    {
        return $user->id === $request->seller_id;
    }
}
