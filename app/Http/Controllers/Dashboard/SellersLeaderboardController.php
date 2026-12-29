<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Dashboard\ResellerDashboardSellersLeaderboardService;
use Feeder\Core\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class SellersLeaderboardController extends Controller
{
    public function __invoke(Request $request, ResellerDashboardSellersLeaderboardService $leaderboard): View
    {
        $actor = $request->user();
        if (! $actor instanceof User) {
            throw new AccessDeniedHttpException('Authentication required.');
        }

        $validated = $request->validate(['period' => ['sometimes', 'required', 'in:month,all']]);

        return view('pages.main.partials.sellers-leaderboard', [
            'sellersLeaderboard' => $leaderboard->leaderboardFor($actor, $validated['period'] ?? 'month'),
        ]);
    }
}
