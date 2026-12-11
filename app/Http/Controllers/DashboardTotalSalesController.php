<?php

namespace App\Http\Controllers;

use App\Services\Dashboard\ResellerDashboardTotalSalesService;
use Feeder\Core\Models\User;
use Feeder\Core\Services\Order\CallCenterAgentEligibilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class DashboardTotalSalesController extends Controller
{
    public function __construct(
        private readonly ResellerDashboardTotalSalesService $totalSales,
        private readonly CallCenterAgentEligibilityService $ccaEligibilityService,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $actor = $request->user();
        if (! $actor instanceof User) {
            throw new AccessDeniedHttpException('Authentication required.');
        }

        if ($this->ccaEligibilityService->isEligible($actor, (int) $actor->company_id)) {
            throw new AccessDeniedHttpException('Call Center Agents cannot access company-wide sales overview.');
        }

        $year = $request->filled('year') ? (int) $request->integer('year') : null;
        $marketId = $request->filled('market_id') ? (int) $request->integer('market_id') : null;

        return response()->json([
            'data' => $this->totalSales->chartFor($actor, $marketId, $year),
        ]);
    }
}
