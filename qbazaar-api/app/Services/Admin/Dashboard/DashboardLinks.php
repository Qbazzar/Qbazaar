<?php

declare(strict_types=1);

namespace App\Services\Admin\Dashboard;

use App\Enums\AdStatus;
use App\Enums\OrderStatus;

/**
 * Where each dashboard card leads: tile key => admin route and its query.
 * A tile only exists for staff who hold the permission of its section, which is
 * the permission the target route requires, so no card links to a page the
 * viewer cannot open. Tiles missing from the map stay plain cards.
 */
final class DashboardLinks
{
    /** @var array<string, array{0: string, 1: array<string, string>}> */
    private const array TARGETS = [
        'users_total' => ['admin.users.index', ['audience' => 'members']],
        'users_new' => ['admin.users.index', ['audience' => 'members']],
        'users_business' => ['admin.users.index', ['audience' => 'members', 'account_type' => 'business']],
        'users_private' => ['admin.users.index', ['audience' => 'members', 'account_type' => 'private']],
        'users_verified' => ['admin.users.index', ['audience' => 'members', 'phone_verified' => '1']],
        'users_active' => ['admin.users.index', ['audience' => 'members', 'active' => '7']],
        'ads_new' => ['admin.ads.index', []],
        'ads_active' => ['admin.ads.index', ['status' => AdStatus::ACTIVE->value]],
        'ads_pending' => ['admin.ads.index', ['status' => AdStatus::PENDING->value]],
        'ads_expired' => ['admin.ads.index', ['status' => AdStatus::EXPIRED->value]],
        'ads_rejected' => ['admin.ads.index', ['status' => AdStatus::REJECTED->value]],
        'orders_total' => ['admin.finance.orders.index', []],
        'orders_gmv' => ['admin.finance.orders.index', ['status' => OrderStatus::COMPLETED->value]],
        'messages_new' => ['admin.conversations.index', []],
        // Absent from the payload while payments are off, so it is never linked then.
        'commission_earned' => ['admin.finance.revenue.index', []],
    ];

    /**
     * @param list<array{key: string, icon: string, tiles: list<array<string, mixed>>}> $groups
     * @return list<array{key: string, icon: string, tiles: list<array<string, mixed>>}>
     */
    public function apply(array $groups): array
    {
        foreach ($groups as &$group) {
            foreach ($group['tiles'] as &$tile) {
                $target = self::TARGETS[$tile['key']] ?? null;
                $tile['href'] = $target ? route($target[0], $target[1], false) : ($tile['href'] ?? null);
            }
            unset($tile);
        }
        unset($group);

        return $groups;
    }
}
