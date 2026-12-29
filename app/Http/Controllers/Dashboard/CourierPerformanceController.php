<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Http\Requests\Dashboard\CourierPerformanceRequest;
use App\Services\Dashboard\ResellerDashboardCourierPerformanceService;
use Illuminate\View\View;

class CourierPerformanceController extends Controller
{
    public function __construct(
        private readonly ResellerDashboardCourierPerformanceService $courierPerformance,
    ) {}

    public function __invoke(CourierPerformanceRequest $request): View
    {
        return view('pages.main.courier-performance', [
            'report' => $this->courierPerformance->reportFor(
                $request->user(),
                $request->marketId(),
                $request->courierId(),
            ),
        ]);
    }
}
