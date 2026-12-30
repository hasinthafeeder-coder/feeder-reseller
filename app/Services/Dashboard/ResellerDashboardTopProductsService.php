<?php

namespace App\Services\Dashboard;

use App\Services\Product\ResellerProductListService;
use Carbon\CarbonImmutable;
use Feeder\Core\Enums\CourierReceiptImportRowMatchResult;
use Feeder\Core\Enums\CourierReceiptImportStatus;
use Feeder\Core\Enums\OrderStatus;
use Feeder\Core\Models\CourierReceiptImportRow;
use Feeder\Core\Models\Order;
use Feeder\Core\Models\User;
use Feeder\Core\Services\Courier\Performance\CourierOutcomeClassification;
use Feeder\Core\Services\Settlement\ResellerEarningEligibilityEvaluator;
use Feeder\Core\Support\CurrencyDisplay;
use Feeder\Core\Support\MarketBusinessDateResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class ResellerDashboardTopProductsService
{
    private const PER_PAGE = 6;

    public function __construct(
        private readonly ResellerProductListService $products,
        private readonly ResellerEarningEligibilityEvaluator $deliveryEvidence,
        private readonly MarketBusinessDateResolver $businessDates,
    ) {}

    /**
     * @param  array{top_search?: string|null, top_start?: string|null, top_end?: string|null, top_page?: int|string|null}  $filters
     * @return array{products: LengthAwarePaginator|null, message: string|null}
     */
    public function for(User $actor, array $filters): array
    {
        $company = $actor->company;
        if ((int) $actor->id <= 0 || (int) $actor->company_id <= 0 || $company === null || (int) $company->id !== (int) $actor->company_id) {
            return ['products' => null, 'message' => 'Top selling products are unavailable.'];
        }

        $market = $company->allowedMarkets()->with('currency')
            ->where('markets.code', 'lk')
            ->where('markets.is_active', true)
            ->first();

        if ($market === null || strtoupper((string) $market->currency?->iso_code) !== 'LKR') {
            return ['products' => null, 'message' => 'Top selling products are unavailable for this market.'];
        }

        $timezone = $this->businessDates->timezoneFor($market);
        $start = ! empty($filters['top_start'])
            ? CarbonImmutable::createFromFormat('!Y-m-d', $filters['top_start'], $timezone)->utc()
            : null;
        $end = ! empty($filters['top_end'])
            ? CarbonImmutable::createFromFormat('!Y-m-d', $filters['top_end'], $timezone)->addDay()->utc()
            : null;

        $productQuery = $this->products->baseQuery($actor)
            ->where('market_id', $market->id)
            ->when(
                filled($filters['top_search'] ?? null),
                fn (Builder $query) => $query->where('name', 'like', '%'.trim($filters['top_search']).'%')
            );
        $productIds = (clone $productQuery)->select('id');
        $totals = [];
        $ambiguous = false;

        Order::query()
            ->where('reseller_company_id', $company->id)
            ->where('market_id', $market->id)
            ->where('currency_id', $market->currency_id)
            ->where('currency_code_snapshot', 'LKR')
            ->whereHas('items', fn (Builder $items) => $items->whereIn('product_id', $productIds))
            ->where(function (Builder $outcomes) use ($start, $end): void {
                $outcomes->where(function (Builder $delivered) use ($start, $end): void {
                    $delivered->where('status', OrderStatus::DELIVERED->value)
                        ->whereExists(function ($rows) use ($start, $end): void {
                            $rows->selectRaw('1')
                                ->from('courier_receipt_import_rows')
                                ->join('courier_receipt_imports', 'courier_receipt_imports.id', '=', 'courier_receipt_import_rows.courier_receipt_import_id')
                                ->whereColumn('courier_receipt_import_rows.matched_order_id', 'orders.id')
                                ->where('courier_receipt_import_rows.match_result', CourierReceiptImportRowMatchResult::MATCHED->value)
                                ->where('courier_receipt_imports.status', CourierReceiptImportStatus::CONFIRMED->value)
                                ->whereNotNull('courier_receipt_imports.confirmed_at')
                                ->when($start, fn ($query) => $query->where('courier_receipt_imports.confirmed_at', '>=', $start))
                                ->when($end, fn ($query) => $query->where('courier_receipt_imports.confirmed_at', '<', $end));
                        });
                })->orWhere(function (Builder $returned) use ($start, $end): void {
                    $returned->where('status', OrderStatus::RETURNED->value)
                        ->whereNotNull('returned_at')
                        ->when($start, fn (Builder $query) => $query->where('returned_at', '>=', $start))
                        ->when($end, fn (Builder $query) => $query->where('returned_at', '<', $end));
                });
            })
            ->with([
                'shipment',
                'items' => fn ($items) => $items->whereIn('product_id', $productIds),
            ])
            ->chunkById(500, function ($orders) use (&$totals, &$ambiguous, $market, $start, $end): void {
                $deliveredIds = $orders->filter(fn (Order $order) => $order->status === OrderStatus::DELIVERED)->modelKeys();
                $rows = CourierReceiptImportRow::query()
                    ->with('import')
                    ->whereIn('matched_order_id', $deliveredIds)
                    ->where('match_result', CourierReceiptImportRowMatchResult::MATCHED->value)
                    ->whereHas('import', fn (Builder $query) => $query
                        ->where('status', CourierReceiptImportStatus::CONFIRMED->value)
                        ->whereNotNull('confirmed_at'))
                    ->orderBy('id')
                    ->get()
                    ->groupBy('matched_order_id');

                foreach ($orders as $order) {
                    $outcome = CourierOutcomeClassification::classify(
                        $order->status,
                        (bool) $order->after_hours,
                        (bool) $order->duplicate_warning_overridden,
                    );
                    if ($outcome === CourierOutcomeClassification::DELIVERED) {
                        $order->setRelation('market', $market);
                        $evidence = $this->deliveryEvidence->resolveConfirmedDeliveryEvidence(
                            $order,
                            null,
                            null,
                            $rows->get($order->id, collect()),
                        );
                        if ($evidence['resolution'] === 'ambiguous') {
                            $ambiguous = true;

                            continue;
                        }
                        if ($evidence['resolution'] !== 'resolved') {
                            continue;
                        }
                        $confirmedAt = $evidence['import']->confirmed_at;
                        if (($start && $confirmedAt->lt($start)) || ($end && $confirmedAt->gte($end))) {
                            continue;
                        }
                    }

                    foreach ($order->items as $item) {
                        $id = (int) $item->product_id;
                        $totals[$id] ??= ['delivered' => 0, 'returned' => 0, 'failed' => 0, 'revenue' => '0.00'];
                        $quantity = (int) $item->quantity;
                        if ($outcome === CourierOutcomeClassification::DELIVERED) {
                            $totals[$id]['delivered'] += $quantity;
                            $totals[$id]['revenue'] = bcadd($totals[$id]['revenue'], (string) $item->line_selling_total, 2);
                        } else {
                            $totals[$id]['returned'] += $quantity;
                            if ($outcome === CourierOutcomeClassification::FAILED) {
                                $totals[$id]['failed'] += $quantity;
                            }
                        }
                    }
                }
            });

        if ($ambiguous) {
            return ['products' => null, 'message' => 'Top selling products are unavailable because delivery confirmations have conflicting dates.'];
        }

        $ranked = collect($totals)->sortKeys()
            ->filter(fn (array $row) => $row['delivered'] > 0)
            ->sort(function (array $left, array $right): int {
                return $right['delivered'] <=> $left['delivered'];
            });
        $page = max(1, (int) ($filters['top_page'] ?? 1));
        $selected = $ranked->forPage($page, self::PER_PAGE);
        $models = (clone $productQuery)->whereKey($selected->keys()->all())->with('images.file')->get()->keyBy('id');
        $items = $selected->map(function (array $row, $id) use ($models, $market): array {
            $eligible = $row['delivered'] + $row['failed'];

            return [
                'product' => $models->get($id),
                'delivered' => $row['delivered'],
                'returned' => $row['returned'],
                'revenue' => CurrencyDisplay::formatAmount($market->currency, $row['revenue']),
                'success_rate' => round($row['delivered'] / $eligible * 100, 1),
            ];
        })->values();
        $paginator = new LengthAwarePaginator($items, $ranked->count(), self::PER_PAGE, $page, [
            'path' => request()->url(),
            'pageName' => 'top_page',
            'query' => request()->except('top_page'),
        ]);

        return ['products' => $paginator, 'message' => null];
    }
}
