<?php

namespace App\Services\Profile;

use App\Services\Dashboard\CcaDashboardService;
use App\Services\Dashboard\ResellerDashboardCallCenterOverviewService;
use App\Services\Dashboard\ResellerDashboardMyTeamService;
use App\Services\Dashboard\ResellerDashboardOrdersOverviewService;
use App\Services\Dashboard\ResellerDashboardProductActivityService;
use App\Services\Dashboard\ResellerDashboardSalesSummaryService;
use App\Services\Settlement\ResellerSettlementInvoiceReadService;
use Feeder\Core\Enums\CompanyClassification;
use Feeder\Core\Enums\CompanyStatus;
use Feeder\Core\Enums\UserStatus;
use Feeder\Core\Models\Company;
use Feeder\Core\Models\User;
use Feeder\Core\Services\Order\CallCenterAgentEligibilityService;
use Feeder\Core\Services\PortalFinancialOverviewMarkets;
use Feeder\Core\Services\Referral\ReferralService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

/**
 * Read-only reseller portal profile page payload.
 *
 * Identity and statistics are always derived from the authenticated user.
 * Company data is used only when it belongs to that user's company_id.
 */
class ResellerMyProfileService
{
    public function __construct(
        private readonly CallCenterAgentEligibilityService $ccaEligibilityService,
        private readonly CcaDashboardService $ccaDashboardService,
        private readonly ResellerDashboardOrdersOverviewService $ordersOverview,
        private readonly ResellerDashboardCallCenterOverviewService $callCenterOverview,
        private readonly ResellerDashboardMyTeamService $myTeam,
        private readonly ResellerDashboardSalesSummaryService $salesSummary,
        private readonly ResellerDashboardProductActivityService $productActivity,
        private readonly PortalFinancialOverviewMarkets $overviewMarkets,
        private readonly ResellerSettlementInvoiceReadService $invoices,
        private readonly ReferralService $referralService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function viewData(User $actor): array
    {
        $actor->loadMissing([
            'profile',
            'company.address',
            'company.homeCountry',
            'company.allowedMarkets',
            'referralCode',
        ]);

        $company = $this->ownedCompany($actor);
        $isCallCenterAgent = $this->isCallCenterAgent($actor);

        return [
            'profile' => $this->profileCard($actor),
            'company' => $this->companyCard($company),
            'markets' => $this->marketCard($company),
            'referral' => $this->referralCard($actor, $isCallCenterAgent),
            'isCallCenterAgent' => $isCallCenterAgent,
            'ccaStatistics' => $isCallCenterAgent ? $this->ccaStatistics($actor) : null,
            'resellerStatistics' => $isCallCenterAgent ? null : $this->resellerStatistics($actor),
        ];
    }

    private function ownedCompany(User $actor): ?Company
    {
        $company = $actor->company;

        if ($company === null || (int) $company->id !== (int) $actor->company_id) {
            return null;
        }

        return $company;
    }

    private function isCallCenterAgent(User $actor): bool
    {
        $companyId = (int) ($actor->company_id ?? 0);

        return $companyId > 0 && $this->ccaEligibilityService->isEligible($actor, $companyId);
    }

    /**
     * @return array<string, mixed>
     */
    private function profileCard(User $actor): array
    {
        $firstName = trim((string) ($actor->profile?->first_name ?? ''));
        $lastName = trim((string) ($actor->profile?->last_name ?? ''));
        $fullName = trim($firstName.' '.$lastName);
        $status = $this->userStatus($actor);

        return [
            'full_name' => $fullName !== '' ? $fullName : trim((string) ($actor->email ?: $actor->phone ?: 'Reseller')),
            'phone' => trim((string) ($actor->phone ?? '')) ?: 'N/A',
            'email' => trim((string) ($actor->email ?? '')) ?: 'N/A',
            'nic' => trim((string) ($actor->profile?->nic ?? '')) ?: 'N/A',
            'address' => trim((string) ($actor->profile?->address ?? '')) ?: 'N/A',
            'joined_label' => $actor->created_at?->format('M d, Y') ?? 'N/A',
            'status_label' => $status['label'],
            'status_class' => $status['class'],
            'photo_url' => $this->imageUrl(
                $actor->profile?->profile_photo ?: $actor->profile?->profile_photo_uuid
            ),
            'role_label' => $this->isCallCenterAgent($actor) ? 'Call Center Agent' : 'Reseller',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function companyCard(?Company $company): array
    {
        $status = $this->companyStatus($company);
        $classification = $company?->company_classification;
        $classificationLabel = $classification instanceof CompanyClassification
            ? $classification->label()
            : (is_string($classification) && $classification !== ''
                ? (CompanyClassification::tryFrom($classification)?->label() ?? $classification)
                : 'N/A');

        return [
            'name' => trim((string) ($company?->name ?? '')) ?: 'N/A',
            'phone' => trim((string) ($company?->phone ?? '')) ?: 'N/A',
            'email' => trim((string) ($company?->email ?? '')) ?: 'N/A',
            'registration_number' => trim((string) ($company?->registration_number ?? '')) ?: 'N/A',
            'address' => trim((string) ($company?->address?->address ?? '')) ?: 'N/A',
            'classification_label' => $classificationLabel,
            'status_label' => $status['label'],
            'status_class' => $status['class'],
            'logo_url' => $this->imageUrl($company?->logo_uuid),
        ];
    }

    /**
     * @return array{home_country: string, allowed_markets: string}
     */
    private function marketCard(?Company $company): array
    {
        $markets = $company?->allowedMarkets?->pluck('name')->filter()->values() ?? collect();

        return [
            'home_country' => trim((string) ($company?->homeCountry?->name ?? '')) ?: 'N/A',
            'allowed_markets' => $markets->isNotEmpty() ? $markets->join(', ') : 'N/A',
        ];
    }

    /**
     * @return array{visible: bool, code: string, link: string|null, status_label: string, status_class: string}
     */
    private function referralCard(User $actor, bool $isCallCenterAgent): array
    {
        if ($isCallCenterAgent) {
            return [
                'visible' => false,
                'code' => 'N/A',
                'link' => null,
                'status_label' => 'N/A',
                'status_class' => 'text-secondary bg-secondary',
            ];
        }

        $referralCode = $actor->referralCode;
        $available = $referralCode !== null && ! $referralCode->trashed();
        $code = $available ? trim((string) $referralCode->code) : '';
        $active = $available && (bool) $referralCode->is_active;

        return [
            'visible' => true,
            'code' => $code !== '' ? $code : 'Not Created',
            'link' => $code !== ''
                ? ($this->referralService->registrationUrl($code)
                    ?? route('reseller.registration.create', ['ref' => $code]))
                : null,
            'status_label' => ! $available
                ? ($referralCode === null ? 'Not Created' : 'Unavailable')
                : ($active ? 'Active' : 'Inactive'),
            'status_class' => $active ? 'text-success bg-success' : 'text-warning bg-warning',
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function ccaStatistics(User $actor): ?array
    {
        try {
            $dashboard = $this->ccaDashboardService->dashboardDataFor($actor);
        } catch (AuthorizationException) {
            return null;
        }

        return [
            'period_label' => (string) ($dashboard['period']['label'] ?? ''),
            'workload' => is_array($dashboard['workload'] ?? null) ? $dashboard['workload'] : [],
            'performance' => is_array($dashboard['performance'] ?? null) ? $dashboard['performance'] : [],
            'pool_available_count' => (int) ($dashboard['pool']['available_count'] ?? 0),
            'commission_rate' => $dashboard['commission']['configured_rate'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function resellerStatistics(User $actor): array
    {
        $showFinance = $actor->hasPermission('dashboard.view');
        $markets = $showFinance
            ? $this->overviewMarkets->viewData($actor)
            : [
                'overviewMarkets' => new Collection(),
                'overviewMarketsUnavailable' => false,
            ];

        $overviewMarkets = $markets['overviewMarkets'] instanceof Collection
            ? $markets['overviewMarkets']
            : new Collection();

        return [
            'orders' => $this->ordersOverview->countsFor($actor),
            'call_center' => $this->callCenterOverview->countsFor($actor),
            'team' => $this->myTeam->summaryFor($actor),
            'sales' => $this->salesSummary->summaryFor($actor),
            'product_arrivals' => (int) ($this->productActivity->arrivalsFor($actor)['count'] ?? 0),
            'show_finance' => $showFinance,
            'overviewMarkets' => $overviewMarkets,
            'overviewMarketsUnavailable' => (bool) ($markets['overviewMarketsUnavailable'] ?? false),
            'marketSummaries' => $showFinance
                ? $this->invoices->financialSummaries($actor, $overviewMarkets)
                : [],
        ];
    }

    /**
     * @return array{label: string, class: string}
     */
    private function userStatus(User $actor): array
    {
        $status = $actor->status instanceof UserStatus
            ? $actor->status
            : UserStatus::tryFrom((string) $actor->status);

        return $this->statusPresentation($status?->value);
    }

    /**
     * @return array{label: string, class: string}
     */
    private function companyStatus(?Company $company): array
    {
        $status = $company?->status instanceof CompanyStatus
            ? $company->status
            : CompanyStatus::tryFrom((string) ($company?->status ?? ''));

        return $this->statusPresentation($status?->value);
    }

    /**
     * @return array{label: string, class: string}
     */
    private function statusPresentation(?string $status): array
    {
        $value = strtoupper(trim((string) $status));

        return [
            'label' => $value !== '' ? ucfirst(strtolower($value)) : 'N/A',
            'class' => match ($value) {
                'ACTIVE' => 'text-success bg-success',
                'PENDING', 'REJECTED' => 'text-danger bg-danger',
                'SUSPENDED' => 'text-warning bg-warning',
                default => 'text-secondary bg-secondary',
            },
        ];
    }

    private function imageUrl(mixed $uuid): string
    {
        $fileUuid = trim((string) $uuid);
        $fallback = asset('assets/images/profile.jpg');

        if ($fileUuid === '' || ! Route::has('files.thumbnail')) {
            return $fallback;
        }

        return route('files.thumbnail', [
            'uuid' => $fileUuid,
            'size' => 'md',
        ]);
    }
}
