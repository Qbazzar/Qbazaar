<?php

declare(strict_types=1);

namespace App\Services\Admin\Dashboard;

use App\Enums\AdStatus;
use App\Enums\OrderStatus;
use App\Services\Payments\PaymentsSwitch;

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
        'users_total' => ['admin.users.index', []],
        'users_new' => ['admin.users.index', []],
        'users_business' => ['admin.users.index', ['account_type' => 'business']],
        'users_private' => ['admin.users.index', ['account_type' => 'private']],
        'users_verified' => ['admin.users.index', ['phone_verified' => '1']],
        'users_active' => ['admin.users.index', ['active' => '7']],
        'ads_new' => ['admin.ads.index', []],
        'ads_active' => ['admin.ads.index', ['status' => AdStatus::ACTIVE->value]],
        'ads_pending' => ['admin.ads.index', ['status' => AdStatus::PENDING->value]],
        'ads_expired' => ['admin.ads.index', ['status' => AdStatus::EXPIRED->value]],
        'ads_rejected' => ['admin.ads.index', ['status' => AdStatus::REJECTED->value]],
        'orders_total' => ['admin.finance.orders.index', []],
        'orders_gmv' => ['admin.finance.orders.index', ['status' => OrderStatus::COMPLETED->value]],
        'messages_new' => ['admin.conversations.index', []],
    ];

    /** Linked only while payments are on: the revenue statement is a payments feature. */
    private const array PAYMENT_ONLY = ['commission_earned' => ['admin.finance.revenue.index', []]];

    public function __construct(private readonly PaymentsSwitch $payments) {}

    /**
     * @param list<array{key: string, icon: string, tiles: list<array<string, mixed>>}> $groups
     * @return list<array{key: string, icon: string, tiles: list<array<string, mixed>>}>
     */
    public function apply(array $groups): array
    {
        $targets = self::TARGETS + ($this->payments->enabled() ? self::PAYMENT_ONLY : []);

        foreach ($groups as &$group) {
            foreach ($group['tiles'] as &$tile) {
                $target = $targets[$tile['key']] ?? null;
                $tile['href'] = $target ? route($target[0], $target[1], false) : ($tile['href'] ?? null);
            }
            unset($tile);
        }
        unset($group);

        return $groups;
    }
}
