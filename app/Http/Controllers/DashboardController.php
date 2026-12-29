<?php

namespace App\Http\Controllers;

use App\Services\Dashboard\ResellerDashboardCallCenterOverviewService;
use App\Services\Dashboard\ResellerDashboardCourierPerformanceService;
use App\Services\Dashboard\ResellerDashboardIntroducerBonusTargetService;
use App\Services\Dashboard\ResellerDashboardMyTeamService;
use App\Services\Dashboard\ResellerDashboardOrdersOverviewService;
use App\Services\Dashboard\ResellerDashboardSellersLeaderboardService;
use App\Services\Dashboard\ResellerDashboardTotalSalesService;
use Feeder\Core\Models\User;
use Feeder\Core\Services\Meeting\MeetingBannerService;
use Feeder\Core\Services\Notification\NotificationInboxService;
use Feeder\Core\Services\Order\CallCenterAgentEligibilityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private readonly NotificationInboxService $inbox,
        private readonly MeetingBannerService $meetingBanners,
        private readonly ResellerDashboardOrdersOverviewService $ordersOverview,
        private readonly ResellerDashboardCallCenterOverviewService $callCenterOverview,
        private readonly ResellerDashboardTotalSalesService $totalSales,
        private readonly ResellerDashboardMyTeamService $myTeam,
        private readonly ResellerDashboardIntroducerBonusTargetService $introducerBonusTarget,
        private readonly ResellerDashboardCourierPerformanceService $courierPerformance,
        private readonly ResellerDashboardSellersLeaderboardService $sellersLeaderboard,
        private readonly CallCenterAgentEligibilityService $ccaEligibilityService,
    ) {}

    public function __invoke(): View|RedirectResponse
    {
        $slides = collect();
        $actor = Auth::user();

        if (
            $actor instanceof User
            && $this->ccaEligibilityService->isEligible($actor, (int) $actor->company_id)
        ) {
            return redirect()->route('cca.dashboard');
        }
        $ordersOverviewCounts = $actor instanceof User
            ? $this->ordersOverview->countsFor($actor)
            : [
                'call_center' => 0,
                'confirmed' => 0,
                'printing' => 0,
                'packaging' => 0,
                'dispatch' => 0,
                'out_of_stock' => 0,
            ];
        $callCenterOverviewCounts = $actor instanceof User
            ? $this->callCenterOverview->countsFor($actor)
            : [
                'pending' => 0,
                'confirm' => 0,
                'first_attempt' => 0,
                'second_attempt' => 0,
                'cancel' => 0,
                'hold' => 0,
            ];
        $totalSalesChart = $actor instanceof User
            ? $this->totalSales->chartFor($actor, null, null)
            : [
                'year' => (int) date('Y'),
                'market' => [
                    'id' => 0,
                    'code' => '',
                    'name' => '',
                    'currency_code' => 'Currency unavailable',
                    'currency_label' => 'Currency unavailable',
                ],
                'years' => [(int) date('Y')],
                'months' => [],
                'totals' => [
                    'orders' => 0,
                    'sales' => 0.0,
                ],
            ];
        $totalSalesMarkets = $actor instanceof User
            ? $this->totalSales->marketsFor($actor)
            : [];
        $myTeamSummary = $actor instanceof User
            ? $this->myTeam->summaryFor($actor)
            : [
                'team_members' => 0,
                'active_members' => 0,
                'inactive_members' => 0,
                'referral_link' => null,
            ];
        $introducerBonusTargetProgress = $actor instanceof User
            ? $this->introducerBonusTarget->progressFor($actor)
            : [
                'available' => false,
                'status' => 'unavailable',
                'message' => 'Monthly target progress is unavailable',
                'eligible_count' => 0,
                'remaining_count' => 0,
                'target' => 0,
                'percent' => 0,
                'bypass_enabled' => false,
                'market' => ['id' => 0, 'code' => '', 'name' => ''],
                'period' => ['year' => 0, 'month' => 0, 'timezone' => ''],
            ];
        $courierPerformanceSummary = $actor instanceof User
            ? $this->courierPerformance->dashboardSummaryFor($actor)
            : ['available' => false, 'reason' => 'forbidden'];
        $sellersLeaderboard = $actor instanceof User && $this->sellersLeaderboard->canView($actor)
            ? $this->sellersLeaderboard->leaderboardFor($actor)
            : null;

        if (
            $actor instanceof User
            && (int) $actor->company_id > 0
            && $actor->hasPermission(NotificationInboxService::PERMISSION_VIEW)
        ) {
            try {
                foreach ($this->inbox->activeBannerRecipientsFor($actor) as $recipient) {
                    $notification = $recipient->notification;
                    if ($notification?->banner_file_uuid) {
                        $slides->push([
                            'kind' => 'notification',
                            'title' => (string) $notification->title,
                            'banner_file_uuid' => (string) $notification->banner_file_uuid,
                            'url' => route('notifications.show', $notification),
                            'sort' => optional($notification->publish_at)?->getTimestamp() ?? 0,
                        ]);
                    }
                }
            } catch (ValidationException) {
                // Keep dashboard usable when inbox visibility cannot be resolved.
            }
        }

        if (
            $actor instanceof User
            && (int) $actor->company_id > 0
            && $actor->hasPermission('meetings.view')
        ) {
            foreach ($this->meetingBanners->activeBannersForReseller($actor) as $meeting) {
                if (! $meeting->banner_file_uuid) {
                    continue;
                }

                $slides->push([
                    'kind' => 'meeting',
                    'title' => (string) $meeting->title,
                    'banner_file_uuid' => (string) $meeting->banner_file_uuid,
                    'url' => route('meetings.show', $meeting),
                    'sort' => optional($meeting->scheduled_at)?->getTimestamp() ?? 0,
                ]);
            }
        }

        $slides = $slides
            ->sortByDesc('sort')
            ->values();

        return view('pages.main.dashboard', [
            'dashboardBanners' => $slides,
            'notificationBanners' => $slides,
            'ordersOverview' => $ordersOverviewCounts,
            'callCenterOverview' => $callCenterOverviewCounts,
            'totalSalesChart' => $totalSalesChart,
            'totalSalesMarkets' => $totalSalesMarkets,
            'myTeam' => $myTeamSummary,
            'introducerBonusTarget' => $introducerBonusTargetProgress,
            'courierPerformance' => $courierPerformanceSummary,
            'sellersLeaderboard' => $sellersLeaderboard,
        ]);
    }
}
