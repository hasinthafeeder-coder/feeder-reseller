<?php

namespace App\Http\Controllers\Integration;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Integration\Concerns\RespondsWithIntegrationJson;
use Feeder\Core\Enums\CompanyStatus;
use Feeder\Core\Enums\IntegrationAuditEventType;
use Feeder\Core\Enums\IntegrationErrorCode;
use Feeder\Core\Enums\IntegrationProvider;
use Feeder\Core\Models\IntegrationClient;
use Feeder\Core\Models\IntegrationGrant;
use Feeder\Core\Services\Integration\IntegrationAuditLogger;
use Feeder\Core\Services\Integration\SelloraCompanyPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IntegrationCompanyController extends Controller
{
    use RespondsWithIntegrationJson;

    public function __construct(
        private readonly SelloraCompanyPresenter $presenter,
        private readonly IntegrationAuditLogger $auditLogger,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        /** @var IntegrationGrant $grant */
        $grant = $request->attributes->get('integration_grant');
        /** @var IntegrationClient $client */
        $client = $request->attributes->get('integration_client');

        // Ignore any caller-supplied company identifier — grant is source of truth.
        $grant->loadMissing('company');

        $company = $grant->company;
        if ($company === null || $company->trashed()) {
            return $this->integrationError(
                $request,
                IntegrationErrorCode::GRANT_INVALID,
                'Authorization grant is invalid.',
                404,
            );
        }

        $companyStatus = $company->status instanceof CompanyStatus
            ? $company->status
            : CompanyStatus::tryFrom((string) $company->status);

        if ($companyStatus !== CompanyStatus::ACTIVE) {
            return $this->integrationError(
                $request,
                IntegrationErrorCode::COMPANY_NOT_ACTIVE,
                'The reseller company is not active.',
                403,
            );
        }

        $this->auditLogger->record(
            IntegrationAuditEventType::COMPANY_READ,
            IntegrationProvider::SELLORA,
            clientId: (int) $client->id,
            grantId: (int) $grant->id,
            companyId: (int) $company->id,
            requestId: $this->integrationRequestId($request),
            ip: $request->ip(),
            userAgent: $request->userAgent(),
            meta: [
                'company_uuid' => $company->uuid,
            ],
        );

        return $this->integrationSuccess($request, $this->presenter->present($grant));
    }
}
