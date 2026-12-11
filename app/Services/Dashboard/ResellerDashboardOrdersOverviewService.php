<?php

namespace App\Services\Dashboard;

use Feeder\Core\Enums\OrderStatus;
use Feeder\Core\Enums\SupplierFulfillmentStatus;
use Feeder\Core\Models\Order;
use Feeder\Core\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Reseller dashboard Orders Overview card counts.
 *
 * Scopes every count to the authenticated reseller company.
 * Status definitions reuse existing Call Center / Ongoing / supplier fulfillment rules:
 * - Call Center: OrderStatus::callCenterStatuses()
 * - Confirmed: OrderStatus::CONFIRMED
 * - Printing: supplier Print queue order statuses (PRINT + PRINTED)
 * - Packaging: OrderStatus::PACKING
 * - Dispatch: OrderStatus::DISPATCHED
 * - Out of Stock: active SupplierFulfillmentStatus::OUT_OF_STOCK (order remains CONFIRMED)
 */
class ResellerDashboardOrdersOverviewService
{
    /**
     * @return array{
     *     call_center: int,
     *     confirmed: int,
     *     printing: int,
     *     packaging: int,
     *     dispatch: int,
     *     out_of_stock: int
     * }
     */
    public function countsFor(User $actor): array
    {
        $empty = [
            'call_center' => 0,
            'confirmed' => 0,
            'printing' => 0,
            'packaging' => 0,
            'dispatch' => 0,
            'out_of_stock' => 0,
        ];

        $companyId = (int) ($actor->company_id ?? 0);
        if ($companyId <= 0) {
            return $empty;
        }

        $statusRows = Order::query()
            ->where('reseller_company_id', $companyId)
            ->toBase()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $callCenter = 0;
        foreach (OrderStatus::callCenterStatusValues() as $status) {
            $callCenter += (int) ($statusRows[$status] ?? 0);
        }

        $printing = (int) ($statusRows[OrderStatus::PRINT->value] ?? 0)
            + (int) ($statusRows[OrderStatus::PRINTED->value] ?? 0);

        $outOfStock = (int) Order::query()
            ->where('reseller_company_id', $companyId)
            ->where('status', OrderStatus::CONFIRMED->value)
            ->whereHas('fulfillment', function (Builder $fulfillment): void {
                $fulfillment->active()
                    ->where('status', SupplierFulfillmentStatus::OUT_OF_STOCK->value);
            })
            ->count();

        return [
            'call_center' => $callCenter,
            'confirmed' => (int) ($statusRows[OrderStatus::CONFIRMED->value] ?? 0),
            'printing' => $printing,
            'packaging' => (int) ($statusRows[OrderStatus::PACKING->value] ?? 0),
            'dispatch' => (int) ($statusRows[OrderStatus::DISPATCHED->value] ?? 0),
            'out_of_stock' => $outOfStock,
        ];
    }
}
