<?php

namespace App\Services\Dashboard;

use Carbon\CarbonImmutable;
use Feeder\Core\Enums\OrderStatus;
use Feeder\Core\Models\Order;
use Feeder\Core\Models\OrderCcaAssignment;
use Feeder\Core\Models\OrderStatusHistory;
use Feeder\Core\Models\User;
use Feeder\Core\Services\Order\CallCenterAgentEligibilityService;
use Feeder\Core\Services\Order\OrderCcaAssignmentService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;

/**
 * Dedicated Call Center Agent (CCA) dashboard read service.
 *
 * All queries strictly derive cca_id and company_id from the authenticated
 * actor. Client-supplied query parameters are never accepted.
 */
class CcaDashboardService
{
    public function __construct(
        private readonly CallCenterAgentEligibilityService $ccaEligibilityService,
        private readonly OrderCcaAssignmentService $ccaAssignmentService,
    ) {}

    /**
     * Build the full Phase 1 dashboard payload for an eligible CCA.
     *
     * @return array<string, mixed>
     *
     * @throws AuthorizationException
     */
    public function dashboardDataFor(User $actor): array
    {
        $companyId = (int) ($actor->company_id ?? 0);
        $ccaId = (int) $actor->id;

        if ($companyId <= 0 || ! $this->ccaEligibilityService->isEligible($actor, $companyId)) {
            throw new AuthorizationException('Only eligible Call Center Agents can access the CCA dashboard.');
        }

        $actor->loadMissing(['profile', 'company', 'role']);

        $timezone = (string) config('app.timezone', 'UTC');
        $now = CarbonImmutable::now($timezone);
        $monthStart = $now->startOfMonth();
        $monthEnd = $now->endOfMonth();

        $workload = $this->currentWorkload($companyId, $ccaId);
        $performance = $this->currentMonthPerformance($companyId, $ccaId, $monthStart, $monthEnd);
        $blockingPoolClaim = $this->ccaAssignmentService->blockingActivePoolClaim($actor, $companyId);
        $poolAvailableCount = $this->poolAvailableCount($companyId);
        $recentAssignments = $this->recentAssignments($companyId, $ccaId);
        $recentActivities = $this->recentActivities($companyId, $ccaId);
        $commission = $this->commissionSummary($actor);

        $fullName = trim(($actor->profile?->first_name ?? '').' '.($actor->profile?->last_name ?? ''));

        return [
            'agent' => [
                'id' => $ccaId,
                'name' => $fullName !== '' ? $fullName : ($actor->phone ?? 'Agent #'.$ccaId),
                'phone' => (string) ($actor->phone ?? ''),
                'company_name' => (string) ($actor->company?->name ?? 'Reseller Company'),
            ],
            'period' => [
                'label' => $now->format('F Y'),
                'start' => $monthStart->toDateString(),
                'end' => $monthEnd->toDateString(),
                'timezone' => $timezone,
            ],
            'workload' => $workload,
            'performance' => $performance,
            'pool' => [
                'available_count' => $poolAvailableCount,
                'blocking_claim' => $blockingPoolClaim !== null ? [
                    'uuid' => (string) $blockingPoolClaim->uuid,
                    'order_number' => (string) $blockingPoolClaim->order_number,
                    'customer_name' => (string) ($blockingPoolClaim->customer_name_snapshot ?? ''),
                    'status' => $blockingPoolClaim->status instanceof OrderStatus
                        ? $blockingPoolClaim->status->value
                        : (string) $blockingPoolClaim->status,
                    'status_label' => $blockingPoolClaim->status instanceof OrderStatus
                        ? $blockingPoolClaim->status->label()
                        : (string) $blockingPoolClaim->status,
                ] : null,
            ],
            'recent_assignments' => $recentAssignments,
            'recent_activities' => $recentActivities,
            'commission' => $commission,
            'permissions' => [
                'can_view_orders' => $actor->hasPermission('orders.view'),
                'can_create_orders' => $actor->hasPermission('orders.create'),
                'can_view_products' => $actor->hasPermission('products.view'),
                'can_view_notifications' => $actor->hasPermission('notifications.view'),
            ],
        ];
    }

    /**
     * Current active call-center workload strictly scoped to orders.cca_id = $ccaId.
     *
     * @return array{
     *     total_active: int,
     *     pending: int,
     *     first_attempt: int,
     *     second_attempt: int,
     *     third_attempt: int,
     *     attempts_total: int,
     *     hold: int,
     *     confirmed: int
     * }
     */
    private function currentWorkload(int $companyId, int $ccaId): array
    {
        $rows = Order::query()
            ->where('reseller_company_id', $companyId)
            ->where('cca_id', $ccaId)
            ->whereIn('status', OrderStatus::callCenterStatusValues())
            ->toBase()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $pending = (int) ($rows[OrderStatus::PENDING->value] ?? 0);
        $firstAttempt = (int) ($rows[OrderStatus::FIRST_ATTEMPT->value] ?? 0);
        $secondAttempt = (int) ($rows[OrderStatus::SECOND_ATTEMPT->value] ?? 0);
        $thirdAttempt = (int) ($rows[OrderStatus::THIRD_ATTEMPT->value] ?? 0);
        $hold = (int) ($rows[OrderStatus::HOLD->value] ?? 0);
        $confirmed = (int) ($rows[OrderStatus::CONFIRMED->value] ?? 0);
        $attemptsTotal = $firstAttempt + $secondAttempt + $thirdAttempt;

        return [
            'total_active' => $pending + $attemptsTotal + $hold + $confirmed,
            'pending' => $pending,
            'first_attempt' => $firstAttempt,
            'second_attempt' => $secondAttempt,
            'third_attempt' => $thirdAttempt,
            'attempts_total' => $attemptsTotal,
            'hold' => $hold,
            'confirmed' => $confirmed,
        ];
    }

    /**
     * Current-month historical performance attributed via order_status_histories.changed_by.
     *
     * Distinct order_id counts avoid double-counting repeated status transitions.
     *
     * @return array{
     *     confirmed_orders: int,
     *     cancelled_orders: int,
     *     attempt_actions: int,
     *     orders_touched: int,
     *     delivered_orders: int,
     *     returned_orders: int,
     *     confirmation_rate: float|null
     * }
     */
    private function currentMonthPerformance(
        int $companyId,
        int $ccaId,
        CarbonImmutable $monthStart,
        CarbonImmutable $monthEnd,
    ): array {
        $baseHistory = OrderStatusHistory::query()
            ->where('order_status_histories.changed_by', $ccaId)
            ->whereBetween('order_status_histories.created_at', [$monthStart, $monthEnd])
            ->whereHas('order', function (Builder $orderQuery) use ($companyId): void {
                $orderQuery->where('reseller_company_id', $companyId);
            });

        $confirmedOrders = (clone $baseHistory)
            ->where('order_status_histories.to_status', OrderStatus::CONFIRMED->value)
            ->distinct('order_status_histories.order_id')
            ->count('order_status_histories.order_id');

        $cancelledOrders = (clone $baseHistory)
            ->where('order_status_histories.to_status', OrderStatus::CANCELLED->value)
            ->distinct('order_status_histories.order_id')
            ->count('order_status_histories.order_id');

        $attemptActions = (clone $baseHistory)
            ->whereIn('order_status_histories.to_status', [
                OrderStatus::FIRST_ATTEMPT->value,
                OrderStatus::SECOND_ATTEMPT->value,
                OrderStatus::THIRD_ATTEMPT->value,
            ])
            ->count();

        $ordersTouched = (clone $baseHistory)
            ->distinct('order_status_histories.order_id')
            ->count('order_status_histories.order_id');

        // Delivered / Returned orders attributed to this CCA (orders.cca_id = $ccaId)
        // whose delivery/return status transition occurred during the current month.
        $deliveredOrders = OrderStatusHistory::query()
            ->where('order_status_histories.to_status', OrderStatus::DELIVERED->value)
            ->whereBetween('order_status_histories.created_at', [$monthStart, $monthEnd])
            ->whereHas('order', function (Builder $orderQuery) use ($companyId, $ccaId): void {
                $orderQuery
                    ->where('reseller_company_id', $companyId)
                    ->where('cca_id', $ccaId);
            })
            ->distinct('order_status_histories.order_id')
            ->count('order_status_histories.order_id');

        $returnedOrders = OrderStatusHistory::query()
            ->where('order_status_histories.to_status', OrderStatus::RETURNED->value)
            ->whereBetween('order_status_histories.created_at', [$monthStart, $monthEnd])
            ->whereHas('order', function (Builder $orderQuery) use ($companyId, $ccaId): void {
                $orderQuery
                    ->where('reseller_company_id', $companyId)
                    ->where('cca_id', $ccaId);
            })
            ->distinct('order_status_histories.order_id')
            ->count('order_status_histories.order_id');

        $decidedOrders = $confirmedOrders + $cancelledOrders;
        $confirmationRate = $decidedOrders > 0
            ? round(($confirmedOrders / $decidedOrders) * 100, 1)
            : null;

        return [
            'confirmed_orders' => $confirmedOrders,
            'cancelled_orders' => $cancelledOrders,
            'attempt_actions' => $attemptActions,
            'orders_touched' => $ordersTouched,
            'delivered_orders' => $deliveredOrders,
            'returned_orders' => $returnedOrders,
            'confirmation_rate' => $confirmationRate,
        ];
    }

    private function poolAvailableCount(int $companyId): int
    {
        return (int) Order::query()
            ->where('reseller_company_id', $companyId)
            ->where('available_in_pool', true)
            ->whereNull('cca_id')
            ->whereIn('status', OrderStatus::callCenterStatusValues())
            ->count();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function recentAssignments(int $companyId, int $ccaId): array
    {
        return OrderCcaAssignment::query()
            ->where('cca_id', $ccaId)
            ->whereHas('order', function (Builder $orderQuery) use ($companyId): void {
                $orderQuery->where('reseller_company_id', $companyId);
            })
            ->with([
                'order:id,uuid,order_number,customer_name_snapshot,primary_phone_snapshot,status',
                'assignedByUser.profile',
            ])
            ->latest('assigned_at')
            ->limit(8)
            ->get()
            ->map(function (OrderCcaAssignment $assignment): array {
                $order = $assignment->order;
                $status = $order?->status instanceof OrderStatus
                    ? $order->status
                    : OrderStatus::tryFrom((string) ($order?->status ?? ''));

                $assignedBy = $assignment->assignedByUser;
                $assignedByName = $assignedBy !== null
                    ? trim(($assignedBy->profile?->first_name ?? '').' '.($assignedBy->profile?->last_name ?? ''))
                    : '';

                return [
                    'order_uuid' => (string) ($order?->uuid ?? ''),
                    'order_number' => (string) ($order?->order_number ?? ''),
                    'customer_name' => (string) ($order?->customer_name_snapshot ?? ''),
                    'status' => $status?->value ?? (string) ($order?->status ?? ''),
                    'status_label' => $status?->label() ?? (string) ($order?->status ?? ''),
                    'origin' => $assignment->origin?->value ?? (string) ($assignment->origin ?? 'direct'),
                    'is_active' => $assignment->unassigned_at === null,
                    'assigned_by' => $assignedByName !== '' ? $assignedByName : ($assignedBy?->phone ?? 'System'),
                    'assigned_at' => $assignment->assigned_at?->toIso8601String(),
                    'assigned_at_human' => $assignment->assigned_at?->diffForHumans() ?? '',
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function recentActivities(int $companyId, int $ccaId): array
    {
        return OrderStatusHistory::query()
            ->where('changed_by', $ccaId)
            ->whereHas('order', function (Builder $orderQuery) use ($companyId): void {
                $orderQuery->where('reseller_company_id', $companyId);
            })
            ->with(['order:id,uuid,order_number,customer_name_snapshot,status'])
            ->latest('created_at')
            ->limit(10)
            ->get()
            ->map(function (OrderStatusHistory $history): array {
                $from = $history->from_status instanceof OrderStatus
                    ? $history->from_status
                    : OrderStatus::tryFrom((string) ($history->from_status ?? ''));
                $to = $history->to_status instanceof OrderStatus
                    ? $history->to_status
                    : OrderStatus::tryFrom((string) ($history->to_status ?? ''));

                return [
                    'order_uuid' => (string) ($history->order?->uuid ?? ''),
                    'order_number' => (string) ($history->order?->order_number ?? ''),
                    'customer_name' => (string) ($history->order?->customer_name_snapshot ?? ''),
                    'from_status' => $from?->value,
                    'from_label' => $from?->label() ?? 'New',
                    'to_status' => $to?->value ?? (string) $history->to_status,
                    'to_label' => $to?->label() ?? (string) $history->to_status,
                    'reason' => $history->reason !== null ? (string) $history->reason : null,
                    'created_at' => $history->created_at?->toIso8601String(),
                    'created_at_human' => $history->created_at?->diffForHumans() ?? '',
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Phase 1 commission summary: exposes only the configured rate from
     * user_profiles.agent_commission_per_order. Never fabricates earnings.
     *
     * @return array{
     *     configured_rate: string|null,
     *     ledger_enabled: bool,
     *     status_message: string
     * }
     */
    private function commissionSummary(User $actor): array
    {
        $rawRate = $actor->profile?->agent_commission_per_order;
        $configuredRate = $rawRate !== null
            ? number_format((float) $rawRate, 2, '.', '')
            : null;

        return [
            'configured_rate' => $configuredRate,
            'ledger_enabled' => false,
            'status_message' => 'Commission tracking not yet enabled',
        ];
    }
}
