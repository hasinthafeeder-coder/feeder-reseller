<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Dashboard\CcaDashboardService;
use Feeder\Core\Models\User;
use Feeder\Core\Services\Notification\NotificationInboxService;
use Feeder\Core\Services\Order\CallCenterAgentEligibilityService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class CcaDashboardController extends Controller
{
    public function __construct(
        private readonly CcaDashboardService $ccaDashboardService,
        private readonly CallCenterAgentEligibilityService $ccaEligibilityService,
        private readonly NotificationInboxService $inbox,
    ) {}

    public function __invoke(Request $request): View
    {
        $actor = $request->user();

        if (
            ! $actor instanceof User
            || ! $this->ccaEligibilityService->isEligible($actor, (int) $actor->company_id)
        ) {
            throw new AccessDeniedHttpException('Only eligible Call Center Agents can access the CCA dashboard.');
        }

        $dashboard = $this->ccaDashboardService->dashboardDataFor($actor);

        $unreadNotifications = 0;
        if (
            (int) $actor->company_id > 0
            && $actor->hasPermission(NotificationInboxService::PERMISSION_VIEW)
        ) {
            try {
                $unreadNotifications = $this->inbox->unreadCountFor($actor);
            } catch (ValidationException) {
                $unreadNotifications = 0;
            }
        }

        return view('pages.main.cca-dashboard', [
            'dashboard' => $dashboard,
            'unreadNotifications' => $unreadNotifications,
        ]);
    }
}
