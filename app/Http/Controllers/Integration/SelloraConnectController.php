<?php

namespace App\Http\Controllers\Integration;

use App\Http\Controllers\Controller;
use Feeder\Core\Enums\IntegrationProvider;
use Feeder\Core\Models\IntegrationClient;
use Feeder\Core\Services\Integration\SelloraGrantAuthorization;
use Feeder\Core\Services\Integration\SelloraGrantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Browser/session connect & revoke for Sellora grants.
 *
 * Uses existing web auth + CSRF. Never exposes service client secrets.
 */
class SelloraConnectController extends Controller
{
    public function __construct(
        private readonly SelloraGrantService $grantService,
        private readonly SelloraGrantAuthorization $authorization,
    ) {
    }

    public function status(Request $request): JsonResponse
    {
        $actor = $request->user();
        $context = $this->authorization->assertCanView($actor);
        $grant = $this->grantService->findActiveForCompany($context['company']);

        return response()->json([
            'data' => [
                'connected' => $grant !== null,
                'grant_uuid' => $grant?->uuid,
                'status' => $grant?->status instanceof \Feeder\Core\Enums\IntegrationGrantStatus
                    ? $grant->status->value
                    : ($grant?->status),
                'environment_namespace' => (string) config('feeder.integration.environment_namespace', ''),
                'company_uuid' => $context['company']->uuid,
                'external_business_id' => ((string) config('feeder.integration.environment_namespace', '')).':'.$context['company']->uuid,
                'authorized_at' => $grant?->authorized_at?->utc()->toIso8601String(),
            ],
        ]);
    }

    public function connect(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'external_tenant_id' => ['nullable', 'string', 'max:191'],
        ]);

        $actor = $request->user();
        $client = $this->resolveActiveSelloraClient();

        $result = $this->grantService->connect(
            $actor,
            $client,
            externalTenantId: $validated['external_tenant_id'] ?? null,
            requestId: $request->header('X-Request-Id'),
            ip: $request->ip(),
            userAgent: $request->userAgent(),
        );

        $payload = [
            'created' => $result['created'],
            'grant_uuid' => $result['grant']->uuid,
            'status' => $result['grant']->status instanceof \Feeder\Core\Enums\IntegrationGrantStatus
                ? $result['grant']->status->value
                : (string) $result['grant']->status,
            'company_uuid' => $result['grant']->company?->uuid,
            'environment_namespace' => $result['grant']->environment_namespace,
            'scopes' => $result['grant']->scopes,
            'grant_token' => $result['grant_token'],
            'grant_token_notice' => $result['grant_token'] !== null
                ? 'Store this grant token securely. It is shown only once.'
                : 'An active grant already existed; token is not re-issued.',
        ];

        return response()->json(['data' => $payload], $result['created'] ? 201 : 200);
    }

    public function revoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $grant = $this->grantService->revokeByFeederUser(
            $request->user(),
            reason: $validated['reason'] ?? null,
            requestId: $request->header('X-Request-Id'),
            ip: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return response()->json([
            'data' => [
                'grant_uuid' => $grant->uuid,
                'status' => $grant->status instanceof \Feeder\Core\Enums\IntegrationGrantStatus
                    ? $grant->status->value
                    : (string) $grant->status,
                'revoked_at' => $grant->revoked_at?->utc()->toIso8601String(),
            ],
        ]);
    }

    private function resolveActiveSelloraClient(): IntegrationClient
    {
        $namespace = (string) config('feeder.integration.environment_namespace', '');

        if ($namespace === '') {
            throw ValidationException::withMessages([
                'environment' => ['FEEDER_INTEGRATION_ENV is not configured.'],
            ]);
        }

        $client = IntegrationClient::query()
            ->where('provider', IntegrationProvider::SELLORA->value)
            ->where('environment_namespace', $namespace)
            ->where('status', 'active')
            ->orderBy('id')
            ->first();

        if ($client === null) {
            throw ValidationException::withMessages([
                'client' => ['No active Sellora integration client is configured for this environment.'],
            ]);
        }

        return $client;
    }
}
