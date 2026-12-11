<?php

namespace App\Http\Controllers\Integration;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Integration\Concerns\RespondsWithIntegrationJson;
use Feeder\Core\Enums\IntegrationAuditEventType;
use Feeder\Core\Enums\IntegrationGrantStatus;
use Feeder\Core\Enums\IntegrationProvider;
use Feeder\Core\Models\IntegrationClient;
use Feeder\Core\Models\IntegrationGrant;
use Feeder\Core\Services\Integration\IntegrationAuditLogger;
use Feeder\Core\Services\Integration\SelloraGrantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class IntegrationGrantController extends Controller
{
    use RespondsWithIntegrationJson;

    public function __construct(
        private readonly SelloraGrantService $grantService,
        private readonly IntegrationAuditLogger $auditLogger,
    ) {
    }

    public function current(Request $request): JsonResponse
    {
        /** @var IntegrationGrant $grant */
        $grant = $request->attributes->get('integration_grant');
        /** @var IntegrationClient $client */
        $client = $request->attributes->get('integration_client');

        $grant->loadMissing('company');

        $this->auditLogger->record(
            IntegrationAuditEventType::GRANT_STATUS_READ,
            IntegrationProvider::SELLORA,
            clientId: (int) $client->id,
            grantId: (int) $grant->id,
            companyId: (int) $grant->company_id,
            requestId: $this->integrationRequestId($request),
            ip: $request->ip(),
            userAgent: $request->userAgent(),
            meta: [
                'grant_uuid' => $grant->uuid,
            ],
        );

        return $this->integrationSuccess($request, $this->presentGrant($grant));
    }

    public function revoke(Request $request): JsonResponse
    {
        /** @var IntegrationGrant $grant */
        $grant = $request->attributes->get('integration_grant');
        /** @var IntegrationClient $client */
        $client = $request->attributes->get('integration_client');

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $revoked = $this->grantService->revokeByService(
                $client,
                $grant,
                reason: $validated['reason'] ?? null,
                requestId: $this->integrationRequestId($request),
                ip: $request->ip(),
                userAgent: $request->userAgent(),
            );
        } catch (ValidationException $exception) {
            throw $exception;
        }

        return $this->integrationSuccess($request, $this->presentGrant($revoked));
    }

    /**
     * @return array<string, mixed>
     */
    private function presentGrant(IntegrationGrant $grant): array
    {
        $grant->loadMissing('company');

        $status = $grant->status instanceof IntegrationGrantStatus
            ? $grant->status->value
            : (string) $grant->status;

        return [
            'grant_uuid' => $grant->uuid,
            'status' => $status,
            'scopes' => $grant->scopes ?? [],
            'company_uuid' => $grant->company?->uuid,
            'environment_namespace' => $grant->environment_namespace,
            'authorized_at' => $grant->authorized_at?->utc()->toIso8601String(),
            'expires_at' => $grant->expires_at?->utc()->toIso8601String(),
            'revoked_at' => $grant->revoked_at?->utc()->toIso8601String(),
            'external_tenant_id' => $grant->external_tenant_id,
        ];
    }
}
