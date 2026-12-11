<?php

namespace App\Services\Dashboard;

use Carbon\CarbonImmutable;
use Feeder\Core\Enums\UserType;
use Feeder\Core\Models\Market;
use Feeder\Core\Models\User;
use Feeder\Core\Services\IntroducerBonus\IntroducerBonusMonthlySettlementService;
use Feeder\Core\Services\IntroducerBonus\IntroducerBonusQualifyingOrderCollector;
use Feeder\Core\Support\MarketBusinessDateResolver;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Reseller dashboard monthly introducer-bonus own-order target progress.
 *
 * Counts courier-confirmed delivered own orders for the current market month
 * using IntroducerBonusQualifyingOrderCollector (confirmed_at → market business date).
 * Target comes from IntroducerBonusMonthlySettlementService::ownOrderTarget().
 * Bypass reads users.introducer_bonus_target_exception only (default false).
 */
class ResellerDashboardIntroducerBonusTargetService
{
    public function __construct(
        private readonly IntroducerBonusQualifyingOrderCollector $orders,
        private readonly IntroducerBonusMonthlySettlementService $settlements,
        private readonly MarketBusinessDateResolver $businessDates,
    ) {}

    /**
     * @return array{
     *     available: bool,
     *     status: string,
     *     message: string,
     *     eligible_count: int,
     *     remaining_count: int,
     *     target: int,
     *     percent: int,
     *     bypass_enabled: bool,
     *     market: array{id: int, code: string, name: string},
     *     period: array{year: int, month: int, timezone: string}
     * }
     */
    public function progressFor(User $actor): array
    {
        $empty = $this->emptyProgress();

        if ((int) ($actor->company_id ?? 0) <= 0) {
            return $empty;
        }

        $userType = $actor->user_type instanceof UserType
            ? $actor->user_type->value
            : (string) $actor->user_type;

        if ($userType !== UserType::OWNER->value) {
            return $empty;
        }

        $market = $this->resolveMarket($actor);
        if ($market === null) {
            return $empty;
        }

        $market->loadMissing('currency');
        $currencyCode = strtoupper(trim((string) ($market->currency?->iso_code ?? '')));
        if ($currencyCode === '') {
            return $empty;
        }

        try {
            $timezone = $this->businessDates->timezoneFor($market);
        } catch (RuntimeException) {
            return $empty;
        }

        $localNow = CarbonImmutable::now($timezone);
        $year = (int) $localNow->year;
        $month = (int) $localNow->month;
        $target = $this->settlements->ownOrderTarget();
        $bypassEnabled = (bool) $actor->introducer_bonus_target_exception;

        try {
            $eligibleCount = count($this->orders->collectForReseller(
                $market,
                $year,
                $month,
                $currencyCode,
                (int) $actor->id,
            ));
        } catch (ValidationException) {
            // Keep the dashboard usable when courier confirmation data is inconsistent.
            return array_merge($empty, [
                'market' => [
                    'id' => (int) $market->id,
                    'code' => (string) $market->code,
                    'name' => (string) $market->name,
                ],
                'period' => [
                    'year' => $year,
                    'month' => $month,
                    'timezone' => $timezone,
                ],
                'target' => $target,
                'bypass_enabled' => $bypassEnabled,
            ]);
        }

        $remaining = max(0, $target - $eligibleCount);
        $percent = $target > 0
            ? (int) min(100, (int) floor(($eligibleCount / $target) * 100))
            : 100;

        if ($bypassEnabled) {
            $status = 'bypassed';
            $message = 'Monthly own-order target waived — you qualify without completing the '.$target.'-order requirement';
            $percent = 100;
            $remaining = 0;
        } elseif ($eligibleCount >= $target) {
            $status = 'completed';
            $message = 'Monthly target achieved';
            $percent = 100;
            $remaining = 0;
        } else {
            $status = 'in_progress';
            $message = 'Complete '.$remaining.' more orders to achieve the monthly target';
        }

        return [
            'available' => true,
            'status' => $status,
            'message' => $message,
            'eligible_count' => $eligibleCount,
            'remaining_count' => $remaining,
            'target' => $target,
            'percent' => $percent,
            'bypass_enabled' => $bypassEnabled,
            'market' => [
                'id' => (int) $market->id,
                'code' => (string) $market->code,
                'name' => (string) $market->name,
            ],
            'period' => [
                'year' => $year,
                'month' => $month,
                'timezone' => $timezone,
            ],
        ];
    }

    /**
     * @return array{
     *     available: bool,
     *     status: string,
     *     message: string,
     *     eligible_count: int,
     *     remaining_count: int,
     *     target: int,
     *     percent: int,
     *     bypass_enabled: bool,
     *     market: array{id: int, code: string, name: string},
     *     period: array{year: int, month: int, timezone: string}
     * }
     */
    private function emptyProgress(): array
    {
        $target = $this->settlements->ownOrderTarget();

        return [
            'available' => false,
            'status' => 'unavailable',
            'message' => 'Monthly target progress is unavailable',
            'eligible_count' => 0,
            'remaining_count' => $target,
            'target' => $target,
            'percent' => 0,
            'bypass_enabled' => false,
            'market' => [
                'id' => 0,
                'code' => '',
                'name' => '',
            ],
            'period' => [
                'year' => 0,
                'month' => 0,
                'timezone' => '',
            ],
        ];
    }

    private function resolveMarket(User $actor): ?Market
    {
        return $this->allowedMarkets($actor)->first();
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
