<?php

namespace App\Services\Dashboard;

use Carbon\CarbonImmutable;
use Feeder\Core\Enums\OrderStatus;
use Feeder\Core\Models\Market;
use Feeder\Core\Models\Order;
use Feeder\Core\Models\User;
use Feeder\Core\Support\CurrencyDisplay;
use Feeder\Core\Support\MarketBusinessDateResolver;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Reseller dashboard Total Sales chart series.
 *
 * Qualifying sale = DELIVERED order for the selected market.
 * Amount = orders.customer_payable_amount.
 * Month bucketing uses delivered_at converted through the market business timezone.
 * Currencies are never mixed across markets.
 */
class ResellerDashboardTotalSalesService
{
    private const MONTH_LABELS = [
        1 => 'Jan',
        2 => 'Feb',
        3 => 'Mar',
        4 => 'Apr',
        5 => 'May',
        6 => 'Jun',
        7 => 'Jul',
        8 => 'Aug',
        9 => 'Sep',
        10 => 'Oct',
        11 => 'Nov',
        12 => 'Dec',
    ];

    public function __construct(
        private readonly MarketBusinessDateResolver $businessDates,
    ) {}

    /**
     * @return list<array{
     *     id: int,
     *     code: string,
     *     name: string,
     *     currency_code: string,
     *     currency_label: string
     * }>
     */
    public function marketsFor(User $actor): array
    {
        return $this->allowedMarkets($actor)
            ->map(function (Market $market): array {
                $currency = $market->currency;

                return [
                    'id' => (int) $market->id,
                    'code' => (string) $market->code,
                    'name' => (string) $market->name,
                    'currency_code' => CurrencyDisplay::inputLabel($currency),
                    'currency_label' => CurrencyDisplay::formatCurrencyDescriptor($currency),
                ];
            })
            ->values()
            ->all();
    }

    public function resolveMarket(User $actor, ?int $marketId): ?Market
    {
        $markets = $this->allowedMarkets($actor);

        if ($markets->isEmpty()) {
            return null;
        }

        if ($marketId !== null && $marketId > 0) {
            $selected = $markets->first(
                static fn (Market $market): bool => (int) $market->id === $marketId
            );

            if ($selected === null) {
                throw ValidationException::withMessages([
                    'market_id' => ['The selected market is not available for your company.'],
                ]);
            }

            return $selected;
        }

        return $markets->first();
    }

    /**
     * @return list<int>
     */
    public function availableYears(User $actor, Market $market): array
    {
        $companyId = (int) ($actor->company_id ?? 0);
        $timezone = $this->businessDates->timezoneFor($market);
        $currentYear = (int) CarbonImmutable::now($timezone)->year;

        if ($companyId <= 0) {
            return [$currentYear];
        }

        $earliest = Order::query()
            ->where('reseller_company_id', $companyId)
            ->where('market_id', (int) $market->id)
            ->where('status', OrderStatus::DELIVERED->value)
            ->whereNotNull('delivered_at')
            ->min('delivered_at');

        $startYear = $currentYear;
        if ($earliest !== null) {
            $startYear = (int) CarbonImmutable::parse((string) $earliest, 'UTC')
                ->timezone($timezone)
                ->year;
        }

        if ($startYear > $currentYear) {
            $startYear = $currentYear;
        }

        $years = [];
        for ($year = $currentYear; $year >= $startYear; $year--) {
            $years[] = $year;
        }

        return $years;
    }

    /**
     * @return array{
     *     year: int,
     *     market: array{id: int, code: string, name: string, currency_code: string, currency_label: string},
     *     years: list<int>,
     *     months: list<array{month: int, label: string, orders: int, sales: float}>,
     *     totals: array{orders: int, sales: float}
     * }
     */
    public function chartFor(User $actor, ?int $marketId, ?int $year): array
    {
        $market = $this->resolveMarket($actor, $marketId);
        $timezone = $market !== null
            ? $this->businessDates->timezoneFor($market)
            : 'UTC';
        $currentYear = (int) CarbonImmutable::now($timezone)->year;
        $selectedYear = $year !== null && $year > 0 ? $year : $currentYear;

        if ($selectedYear < 2000 || $selectedYear > ($currentYear + 1)) {
            throw ValidationException::withMessages([
                'year' => ['The selected year is invalid.'],
            ]);
        }

        if ($market === null) {
            return [
                'year' => $selectedYear,
                'market' => [
                    'id' => 0,
                    'code' => '',
                    'name' => '',
                    'currency_code' => CurrencyDisplay::UNAVAILABLE_LABEL,
                    'currency_label' => CurrencyDisplay::UNAVAILABLE_LABEL,
                ],
                'years' => [$currentYear],
                'months' => $this->emptyMonths(),
                'totals' => [
                    'orders' => 0,
                    'sales' => 0.0,
                ],
            ];
        }

        $years = $this->availableYears($actor, $market);
        if (! in_array($selectedYear, $years, true)) {
            $years[] = $selectedYear;
            rsort($years);
        }

        $months = $this->monthlySeries($actor, $market, $selectedYear);
        $ordersTotal = 0;
        $salesTotal = 0.0;
        foreach ($months as $month) {
            $ordersTotal += $month['orders'];
            $salesTotal += $month['sales'];
        }

        $currency = $market->currency;

        return [
            'year' => $selectedYear,
            'market' => [
                'id' => (int) $market->id,
                'code' => (string) $market->code,
                'name' => (string) $market->name,
                'currency_code' => CurrencyDisplay::inputLabel($currency),
                'currency_label' => CurrencyDisplay::formatCurrencyDescriptor($currency),
            ],
            'years' => $years,
            'months' => $months,
            'totals' => [
                'orders' => $ordersTotal,
                'sales' => round($salesTotal, 2),
            ],
        ];
    }

    /**
     * @return list<array{month: int, label: string, orders: int, sales: float}>
     */
    private function monthlySeries(User $actor, Market $market, int $year): array
    {
        $companyId = (int) ($actor->company_id ?? 0);
        $empty = $this->emptyMonths();

        if ($companyId <= 0) {
            return $empty;
        }

        $timezone = $this->businessDates->timezoneFor($market);
        $yearStart = CarbonImmutable::create($year, 1, 1, 0, 0, 0, $timezone)->utc();
        $yearEndExclusive = CarbonImmutable::create($year + 1, 1, 1, 0, 0, 0, $timezone)->utc();

        $selectParts = [];
        $bindings = [];
        $monthBounds = [];

        for ($month = 1; $month <= 12; $month++) {
            $monthStart = CarbonImmutable::create($year, $month, 1, 0, 0, 0, $timezone)->utc();
            $monthEndExclusive = $monthStart->timezone($timezone)->addMonth()->startOfMonth()->utc();
            $monthBounds[$month] = [
                $monthStart->toDateTimeString(),
                $monthEndExclusive->toDateTimeString(),
            ];
        }

        foreach ($monthBounds as $month => [$monthStart, $monthEndExclusive]) {
            $selectParts[] = 'SUM(CASE WHEN delivered_at >= ? AND delivered_at < ? THEN 1 ELSE 0 END) as orders_'.$month;
            $bindings[] = $monthStart;
            $bindings[] = $monthEndExclusive;
        }

        foreach ($monthBounds as $month => [$monthStart, $monthEndExclusive]) {
            $selectParts[] = 'SUM(CASE WHEN delivered_at >= ? AND delivered_at < ? THEN customer_payable_amount ELSE 0 END) as sales_'.$month;
            $bindings[] = $monthStart;
            $bindings[] = $monthEndExclusive;
        }

        $row = Order::query()
            ->where('reseller_company_id', $companyId)
            ->where('market_id', (int) $market->id)
            ->where('status', OrderStatus::DELIVERED->value)
            ->whereNotNull('delivered_at')
            ->where('delivered_at', '>=', $yearStart->toDateTimeString())
            ->where('delivered_at', '<', $yearEndExclusive->toDateTimeString())
            ->toBase()
            ->selectRaw(implode(', ', $selectParts), $bindings)
            ->first();

        $months = [];
        for ($month = 1; $month <= 12; $month++) {
            $ordersKey = 'orders_'.$month;
            $salesKey = 'sales_'.$month;

            $months[] = [
                'month' => $month,
                'label' => self::MONTH_LABELS[$month],
                'orders' => (int) ($row->{$ordersKey} ?? 0),
                'sales' => round((float) ($row->{$salesKey} ?? 0), 2),
            ];
        }

        return $months;
    }

    /**
     * @return list<array{month: int, label: string, orders: int, sales: float}>
     */
    private function emptyMonths(): array
    {
        $months = [];
        foreach (self::MONTH_LABELS as $month => $label) {
            $months[] = [
                'month' => $month,
                'label' => $label,
                'orders' => 0,
                'sales' => 0.0,
            ];
        }

        return $months;
    }

    /**
     * @return Collection<int, Market>
     */
    private function allowedMarkets(User $actor): Collection
    {
        $company = $actor->company;
        if ($company === null) {
            return collect();
        }

        $markets = $company->allowedMarkets()
            ->with('currency')
            ->where('markets.is_active', true)
            ->get();

        $byCode = [];
        foreach ($markets as $market) {
            $byCode[strtolower(trim((string) $market->code))] = $market;
        }

        $ordered = collect();
        foreach (['lk', 'my'] as $code) {
            if (isset($byCode[$code])) {
                $ordered->push($byCode[$code]);
                unset($byCode[$code]);
            }
        }

        $remaining = collect(array_values($byCode))
            ->sortBy(static fn (Market $market): string => strtolower((string) $market->name))
            ->values();

        return $ordered->concat($remaining)->values();
    }
}
