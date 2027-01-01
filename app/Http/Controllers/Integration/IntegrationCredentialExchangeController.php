<?php

namespace App\Http\Controllers\Integration;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Integration\Concerns\RespondsWithIntegrationJson;
use Feeder\Core\Enums\IntegrationErrorCode;
use Feeder\Core\Models\IntegrationClient;
use Feeder\Core\Services\Integration\BizBotGrantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class IntegrationCredentialExchangeController extends Controller
{
    use RespondsWithIntegrationJson;

    public function __construct(
        private readonly BizBotGrantService $grantService,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        /** @var IntegrationClient $client */
        $client = $request->attributes->get('integration_client');

        $validated = $request->validate([
            'api_key' => ['required', 'string', 'max:80'],
            'api_secret' => ['required', 'string', 'max:191'],
            'external_tenant_id' => ['required', 'string', 'max:191'],
        ]);

        try {
            $result = $this->grantService->exchange(
                $client,
                $validated['api_key'],
                $validated['api_secret'],
                $validated['external_tenant_id'],
                requestId: $this->integrationRequestId($request),
                ip: $request->ip(),
                userAgent: $request->userAgent(),
            );
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first() ?: 'Request validation failed.';
            $status = str_contains(strtolower((string) $message), 'invalid') ? 401 : 422;
            $code = $status === 401
                ? IntegrationErrorCode::SERVICE_UNAUTHORIZED
                : IntegrationErrorCode::VALIDATION_FAILED;

            if (str_contains(strtolower((string) $message), 'environment')) {
                $code = IntegrationErrorCode::ENVIRONMENT_MISMATCH;
                $status = 422;
            }

            return $this->integrationError($request, $code, (string) $message, $status, $exception->errors());
        }

        $grant = $result['grant'];
        $grant->loadMissing('company');

        return $this->integrationSuccess($request, [
            'grant_uuid' => $grant->uuid,
            'grant_token' => $result['grant_token'],
            'company_uuid' => $grant->company?->uuid,
            'company_name' => $grant->company?->name,
            'environment_namespace' => $grant->environment_namespace,
            'external_tenant_id' => $grant->external_tenant_id,
            'scopes' => $grant->scopes ?? [],
            'authorized_at' => $grant->authorized_at?->toIso8601String(),
            'expires_at' => $grant->expires_at?->toIso8601String(),
            'status' => $grant->status instanceof \Feeder\Core\Enums\IntegrationGrantStatus
                ? $grant->status->value
                : (string) $grant->status,
        ]);
    }
}
