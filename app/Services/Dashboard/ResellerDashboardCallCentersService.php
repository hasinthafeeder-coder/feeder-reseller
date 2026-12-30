<?php

namespace App\Services\Dashboard;

use App\Services\CallCenter\AgentService;
use Carbon\CarbonImmutable;
use Feeder\Core\Enums\OrderStatus;
use Feeder\Core\Enums\PortalCode;
use Feeder\Core\Enums\UserType;
use Feeder\Core\Models\Order;
use Feeder\Core\Models\OrderStatusHistory;
use Feeder\Core\Models\User;
use Feeder\Core\Services\Order\CallCenterAgentEligibilityService;
use Feeder\Core\Support\MarketBusinessDateResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Reseller dashboard Call Centers card.
 *
 * Rows are Call Center Agent users of the authenticated reseller company
 * (employee users with the reseller call-center-agent role). There is no
 * separate call-center company entity.
 *
 * Workload counts use orders currently assigned through orders.cca_id.
 * Success rate reuses the CCA dashboard confirmation-rate definition:
 * distinct orders the agent confirmed divided by confirmed plus cancelled.
 */
class ResellerDashboardCallCentersService
{
    public const PERMISSION = 'dashboard.view';

    private const PER_PAGE = 5;

    public function __construct(
        private readonly CallCenterAgentEligibilityService $ccaEligibility,
        private readonly ResellerDashboardTotalSalesService $markets,
        private readonly MarketBusinessDateResolver $businessDates,
    ) {}

    public function canView(User $actor): bool
    {
        $companyId = (int) ($actor->company_id ?? 0);

        return $companyId > 0
            && $actor->hasPermission(self::PERMISSION)
            && ! $this->ccaEligibility->isEligible($actor, $companyId);
    }

    /**
     * @param  array{cc_search?: string|null, cc_start?: string|null, cc_end?: string|null, cc_page?: int|string|null}  $filters
     * @return array{rows: LengthAwarePaginator|null, message: string|null}
     */
    public function for(User $actor, array $filters): array
    {
        if (! $this->canView($actor)) {
            return ['rows' => null, 'message' => 'Call centers are unavailable.'];
        }

        $companyId = (int) $actor->company_id;
        $timezone = $this->timezoneFor($actor);
        $start = ! empty($filters['cc_start'])
            ? CarbonImmutable::createFromFormat('!Y-m-d', $filters['cc_start'], $timezone)->utc()
            : null;
        $end = ! empty($filters['cc_end'])
            ? CarbonImmutable::createFromFormat('!Y-m-d', $filters['cc_end'], $timezone)->addDay()->utc()
            : null;

        $agents = $this->agentQuery($companyId)
            ->with('profile')
            ->when(
                filled($filters['cc_search'] ?? null),
                function (Builder $query) use ($filters): void {
                    $like = '%'.trim((string) $filters['cc_search']).'%';
                    $query->where(function (Builder $inner) use ($like): void {
                        $inner->where('users.phone', 'like', $like)
                            ->orWhere('users.email', 'like', $like)
                            ->orWhereHas('profile', function (Builder $profileQuery) use ($like): void {
                                $profileQuery->where('first_name', 'like', $like)
                                    ->orWhere('last_name', 'like', $like)
                                    ->orWhereRaw(
                                        "CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, '')) LIKE ?",
                                        [$like]
                                    );
                            });
                    });
                }
            )
            ->orderBy('users.id')
            ->paginate(self::PER_PAGE, ['users.*'], 'cc_page', max(1, (int) ($filters['cc_page'] ?? 1)));

        $agents->withQueryString();
        $agents->setPath(request()->url());
        $agents->fragment('call-centers');

        $agentIds = $agents->getCollection()->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $workload = $this->workloadByAgent($companyId, $agentIds, $start, $end);
        $successRates = $this->successRatesByAgent($companyId, $agentIds, $start, $end);

        $agents->setCollection($agents->getCollection()->map(function (User $agent) use ($workload, $successRates): array {
            $counts = $workload[(int) $agent->id] ?? [];
            $firstName = trim((string) ($agent->profile?->first_name ?? ''));
            $lastName = trim((string) ($agent->profile?->last_name ?? ''));
            $fullName = trim($firstName.' '.$lastName);

            return [
                'id' => (int) $agent->id,
                'name' => $fullName !== '' ? $fullName : 'Call Center Agent',
                'pending' => (int) ($counts[OrderStatus::PENDING->value] ?? 0),
                'first_attempt' => (int) ($counts[OrderStatus::FIRST_ATTEMPT->value] ?? 0),
                'second_attempt' => (int) ($counts[OrderStatus::SECOND_ATTEMPT->value] ?? 0),
                'third_attempt' => (int) ($counts[OrderStatus::THIRD_ATTEMPT->value] ?? 0),
                'confirmed' => (int) ($counts[OrderStatus::CONFIRMED->value] ?? 0),
                'success_rate' => $successRates[(int) $agent->id] ?? null,
            ];
        }));

        return [
            'rows' => $agents,
            'message' => $agents->total() === 0
                ? (filled($filters['cc_search'] ?? null) || $start !== null || $end !== null
                    ? 'No call centers match the current filters.'
                    : 'No call centers are configured for your company.')
                : null,
        ];
    }

    private function timezoneFor(User $actor): string
    {
        $market = $this->markets->resolveMarket($actor, null);

        return $market !== null
            ? $this->businessDates->timezoneFor($market)
            : (string) config('app.timezone', 'UTC');
    }

    private function agentQuery(int $companyId): Builder
    {
        return User::query()
            ->where('users.company_id', $companyId)
            ->where('users.user_type', UserType::EMPLOYEE->value)
            ->whereNull('users.deleted_at')
            ->whereHas('role', function (Builder $roleQuery): void {
                $roleQuery
                    ->where('slug', AgentService::ROLE_SLUG)
                    ->whereNull('deleted_at')
                    ->whereHas('portal', fn (Builder $portalQuery) => $portalQuery->where('code', PortalCode::RESELLER->value));
            });
    }

    /**
     * @param  list<int>  $agentIds
     * @return array<int, array<string, int>>
     */
    private function workloadByAgent(int $companyId, array $agentIds, ?CarbonImmutable $start, ?CarbonImmutable $end): array
    {
        if ($agentIds === []) {
            return [];
        }

        $rows = Order::query()
            ->where('reseller_company_id', $companyId)
            ->whereIn('cca_id', $agentIds)
            ->whereIn('status', OrderStatus::callCenterStatusValues())
            ->when($start !== null, fn (Builder $query) => $query->where('created_at', '>=', $start->toDateTimeString()))
            ->when($end !== null, fn (Builder $query) => $query->where('created_at', '<', $end->toDateTimeString()))
            ->toBase()
            ->selectRaw('cca_id, status, COUNT(*) as aggregate')
            ->groupBy('cca_id', 'status')
            ->get();

        $workload = [];
        foreach ($rows as $row) {
            $workload[(int) $row->cca_id][(string) $row->status] = (int) $row->aggregate;
        }

        return $workload;
    }

    /**
     * @param  list<int>  $agentIds
     * @return array<int, float>
     */
    private function successRatesByAgent(int $companyId, array $agentIds, ?CarbonImmutable $start, ?CarbonImmutable $end): array
    {
        if ($agentIds === []) {
            return [];
        }

        $rows = OrderStatusHistory::query()
            ->whereIn('order_status_histories.changed_by', $agentIds)
            ->whereIn('order_status_histories.to_status', [
                OrderStatus::CONFIRMED->value,
                OrderStatus::CANCELLED->value,
            ])
            ->when($start !== null, fn (Builder $query) => $query->where('order_status_histories.created_at', '>=', $start->toDateTimeString()))
            ->when($end !== null, fn (Builder $query) => $query->where('order_status_histories.created_at', '<', $end->toDateTimeString()))
            ->whereHas('order', function (Builder $orderQuery) use ($companyId): void {
                $orderQuery->where('reseller_company_id', $companyId);
            })
            ->toBase()
            ->selectRaw('changed_by, to_status, COUNT(DISTINCT order_id) as aggregate')
            ->groupBy('changed_by', 'to_status')
            ->get();

        $confirmed = [];
        $cancelled = [];
        foreach ($rows as $row) {
            $agentId = (int) $row->changed_by;
            if ((string) $row->to_status === OrderStatus::CONFIRMED->value) {
                $confirmed[$agentId] = (int) $row->aggregate;
            }
            if ((string) $row->to_status === OrderStatus::CANCELLED->value) {
                $cancelled[$agentId] = (int) $row->aggregate;
            }
        }

        $rates = [];
        foreach ($agentIds as $agentId) {
            $decided = ($confirmed[$agentId] ?? 0) + ($cancelled[$agentId] ?? 0);
            if ($decided > 0) {
                $rates[$agentId] = round((($confirmed[$agentId] ?? 0) / $decided) * 100, 1);
            }
        }

        return $rates;
    }
}
