<?php

namespace App\Services\Dashboard;

use Feeder\Core\Enums\OrderStatus;
use Feeder\Core\Models\Order;
use Feeder\Core\Models\User;

/**
 * Reseller dashboard Call Center Overview card counts.
 *
 * Scopes every count to the authenticated reseller company.
 * Status definitions reuse OrderStatus Call Center actionable workflow values:
 * - Pending: PENDING
 * - Confirm: CONFIRMED
 * - First Attempt: 1ST_ATTEMPT
 * - Second Attempt: 2ND_ATTEMPT
 * - Cancel: CANCELLED
 * - Hold: HOLD
 *
 * 3RD_ATTEMPT exists in Call Center statuses but has no card in this UI.
 */
class ResellerDashboardCallCenterOverviewService
{
    /**
     * @return array{
     *     pending: int,
     *     confirm: int,
     *     first_attempt: int,
     *     second_attempt: int,
     *     cancel: int,
     *     hold: int
     * }
     */
    public function countsFor(User $actor): array
    {
        $empty = [
            'pending' => 0,
            'confirm' => 0,
            'first_attempt' => 0,
            'second_attempt' => 0,
            'cancel' => 0,
            'hold' => 0,
        ];

        $companyId = (int) ($actor->company_id ?? 0);
        if ($companyId <= 0) {
            return $empty;
        }

        $statusRows = Order::query()
            ->where('reseller_company_id', $companyId)
            ->whereIn('status', OrderStatus::callCenterActionableStatusValues())
            ->toBase()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        return [
            'pending' => (int) ($statusRows[OrderStatus::PENDING->value] ?? 0),
            'confirm' => (int) ($statusRows[OrderStatus::CONFIRMED->value] ?? 0),
            'first_attempt' => (int) ($statusRows[OrderStatus::FIRST_ATTEMPT->value] ?? 0),
            'second_attempt' => (int) ($statusRows[OrderStatus::SECOND_ATTEMPT->value] ?? 0),
            'cancel' => (int) ($statusRows[OrderStatus::CANCELLED->value] ?? 0),
            'hold' => (int) ($statusRows[OrderStatus::HOLD->value] ?? 0),
        ];
    }
}
