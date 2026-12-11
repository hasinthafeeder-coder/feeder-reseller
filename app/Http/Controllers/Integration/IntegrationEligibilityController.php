<?php

namespace App\Http\Controllers\Integration;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Integration\Concerns\RespondsWithIntegrationJson;
use Feeder\Core\Enums\IntegrationAuditEventType;
use Feeder\Core\Enums\IntegrationProvider;
use Feeder\Core\Models\IntegrationClient;
use Feeder\Core\Models\IntegrationGrant;
use Feeder\Core\Services\Integration\IntegrationAuditLogger;
use Feeder\Core\Services\Integration\SelloraEligibilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IntegrationEligibilityController extends Controller
{
    use RespondsWithIntegrationJson;

    public function __construct(
        private readonly SelloraEligibilityService $eligibilityService,
        private readonly IntegrationAuditLogger $auditLogger,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        /** @var IntegrationGrant $grant */
        $grant = $request->attributes->get('integration_grant');
        /** @var IntegrationClient $client */
        $client = $request->attributes->get('integration_client');

        $payload = $this->eligibilityService->evaluate($client, $grant);

        $this->auditLogger->record(
            IntegrationAuditEventType::ELIGIBILITY_READ,
            IntegrationProvider::SELLORA,
            clientId: (int) $client->id,
            grantId: (int) $grant->id,
            companyId: (int) $grant->company_id,
            requestId: $this->integrationRequestId($request),
            ip: $request->ip(),
            userAgent: $request->userAgent(),
            meta: [
                'status' => $payload['status'],
                'reason_codes' => $payload['reason_codes'],
            ],
        );

        return $this->integrationSuccess($request, $payload);
    }
}
