<?php

namespace App\Services\Dashboard;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Feeder\Core\Enums\OrderPaymentMethod;
use Feeder\Core\Enums\OrderPaymentReviewStatus;
use Feeder\Core\Enums\OrderStatus;
use Feeder\Core\Enums\PortalCode;
use Feeder\Core\Models\Company;
use Feeder\Core\Models\Order;
use Feeder\Core\Models\User;
use Feeder\Core\Services\Order\CallCenterAgentEligibilityService;
use Feeder\Core\Support\MarketBusinessDateResolver;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class ResellerDashboardSellersLeaderboardService
{
    public function __construct(
        private readonly ResellerDashboardTotalSalesService $markets,
        private readonly MarketBusinessDateResolver $businessDates,
        private readonly CallCenterAgentEligibilityService $ccaEligibility,
    ) {}

    public function canView(User $actor): bool
    {
        return (int) $actor->company_id > 0
            && ($actor->company?->isResellerCompany() ?? false)
            && $actor->hasPermission('dashboard.view')
            && ! $this->ccaEligibility->isEligible($actor, (int) $actor->company_id);
    }

    /**
     * @return array{period: string, available: bool, entries: list<array{company_name: string, reseller_name: string, logo_uuid: ?string, cod: string, orders: int}>, own_entry: ?array{rank: int, company_name: string, reseller_name: string, logo_uuid: ?string, cod: string, orders: int}}
     */
    public function leaderboardFor(User $actor, string $period = 'month'): array
    {
        if (! $this->canView($actor)) {
            throw new AuthorizationException('You do not have access to the sellers leaderboard.');
        }

        if (! in_array($period, ['today', 'week', 'month', 'year', 'all'], true)) {
            throw ValidationException::withMessages([
                'period' => ['The selected period is invalid.'],
            ]);
        }

        $marketId = collect($this->markets->marketsFor($actor))
            ->first(static fn (array $market): bool => strtolower(trim($market['code'])) === 'lk')['id'] ?? null;
        $market = $marketId === null ? null : $this->markets->resolveMarket($actor, $marketId);

        if ($market === null || strtoupper((string) $market->currency?->iso_code) !== 'LKR') {
            return ['period' => $period, 'available' => false, 'entries' => [], 'own_entry' => null];
        }

        $orders = Order::query()
            ->where('market_id', $market->id)
            ->where('currency_id', $market->currency_id)
            ->where('status', OrderStatus::DELIVERED->value)
            ->whereNotNull('delivered_at')
            ->whereDoesntHave('paymentSubmissions', function (Builder $query): void {
                $query->where('method', OrderPaymentMethod::BANK_TRANSFER->value)
                    ->where('review_status', OrderPaymentReviewStatus::APPROVED->value);
            });

        if ($period !== 'all') {
            $now = CarbonImmutable::now($this->businessDates->timezoneFor($market));
            [$start, $end] = match ($period) {
                'today' => [$now->startOfDay(), $now->startOfDay()->addDay()],
                'week' => [$now->startOfWeek(CarbonInterface::MONDAY), $now->startOfWeek(CarbonInterface::MONDAY)->addWeek()],
                'month' => [$now->startOfMonth(), $now->startOfMonth()->addMonth()],
                'year' => [$now->startOfYear(), $now->startOfYear()->addYear()],
            };
            $orders->where('delivered_at', '>=', $start->utc()->toDateTimeString())
                ->where('delivered_at', '<', $end->utc()->toDateTimeString());
        }

        $totals = $orders->selectRaw('reseller_company_id, COUNT(*) as order_count, SUM(customer_payable_amount) as cod_total')
            ->groupBy('reseller_company_id');

        $companies = Company::query()
            ->joinSub($totals, 'leaderboard_orders', 'leaderboard_orders.reseller_company_id', '=', 'companies.id')
            ->whereHas('portal', fn (Builder $query) => $query->where('code', PortalCode::RESELLER->value))
            ->with('owner.profile')
            ->select('companies.*', 'leaderboard_orders.order_count', 'leaderboard_orders.cod_total')
            ->orderByDesc('leaderboard_orders.cod_total')
            ->orderBy('companies.id')
            ->get();

        $ownEntry = null;
        $entries = $companies->map(static function (Company $company, int $index) use ($actor, &$ownEntry): array {
            $owner = $company->owner;
            $name = $owner !== null && (int) $owner->company_id === (int) $company->id
                ? trim(($owner->profile?->first_name ?? '').' '.($owner->profile?->last_name ?? ''))
                : '';

            $entry = [
                'company_name' => (string) $company->name,
                'reseller_name' => $name !== '' ? $name : 'Reseller unavailable',
                'logo_uuid' => $company->logo_uuid ?: null,
                'cod' => number_format((float) $company->cod_total, 2, '.', ','),
                'orders' => (int) $company->order_count,
            ];
            if ((int) $company->id === (int) $actor->company_id) {
                $ownEntry = ['rank' => $index + 1] + $entry;
            }

            return $entry;
        })->all();

        return ['period' => $period, 'available' => true, 'entries' => $entries, 'own_entry' => $ownEntry];
    }
}
