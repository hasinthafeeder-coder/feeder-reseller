<?php

namespace App\Services\Dashboard;

use Feeder\Core\Models\Market;
use Feeder\Core\Models\User;
use Feeder\Core\Services\Courier\Performance\CourierPerformanceScope;
use Feeder\Core\Services\Courier\Performance\CourierPerformanceService;
use Feeder\Core\Services\Order\CallCenterAgentEligibilityService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Courier delivery performance for the authenticated reseller's own company.
 *
 * Company scope comes from the actor; the market must be one of the company's
 * allowed markets. Call Center Agents are excluded, as for other company-wide
 * dashboard figures.
 */
class ResellerDashboardCourierPerformanceService
{
    public const PERMISSION = 'dashboard.view';

    public const DASHBOARD_ROW_LIMIT = 5;

    public function __construct(
        private readonly CourierPerformanceService $performance,
        private readonly ResellerDashboardTotalSalesService $markets,
        private readonly CallCenterAgentEligibilityService $ccaEligibility,
    ) {}

    public function canView(User $actor): bool
    {
        $companyId = (int) ($actor->company_id ?? 0);

        return $companyId > 0
            && $actor->hasPermission(self::PERMISSION)
            && ! $this->ccaEligibility->isEligible($actor, $companyId);
    }

    /**
     * @return array<string, mixed>
     */
    public function dashboardSummaryFor(User $actor): array
    {
        if (! $this->canView($actor)) {
            return ['available' => false, 'reason' => 'forbidden'];
        }

        $market = $this->markets->resolveMarket($actor, null);

        if ($market === null) {
            return ['available' => false, 'reason' => 'no_market'];
        }

        $summary = $this->performance->courierSummary($this->scopeFor($actor, $market));

        return [
            'available' => true,
            'reason' => null,
            'market' => $this->marketPayload($market),
            'period' => $summary['period'],
            'couriers' => array_slice($summary['couriers'], 0, self::DASHBOARD_ROW_LIMIT),
            'courier_count' => count($summary['couriers']),
            'totals' => $summary['totals'],
            'diagnostics' => $summary['diagnostics'],
        ];
    }

    /**
     * @return array<string, mixed>
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function reportFor(User $actor, ?int $marketId, ?int $courierId): array
    {
        if (! $this->canView($actor)) {
            throw new AuthorizationException('You do not have access to courier performance.');
        }

        $market = $this->markets->resolveMarket($actor, $marketId);

        if ($market === null) {
            return [
                'available' => false,
                'markets' => [],
                'market' => null,
            ];
        }

        return [
            'available' => true,
            'markets' => $this->markets->marketsFor($actor),
            'market' => $this->marketPayload($market),
        ] + $this->performance->report($this->scopeFor($actor, $market), $courierId);
    }

    private function scopeFor(User $actor, Market $market): CourierPerformanceScope
    {
        return CourierPerformanceScope::forResellerCompany((int) $actor->company_id, (int) $market->id);
    }

    /**
     * @return array{id: int, code: string, name: string}
     */
    private function marketPayload(Market $market): array
    {
        return [
            'id' => (int) $market->id,
            'code' => (string) $market->code,
            'name' => (string) $market->name,
        ];
    }
}
