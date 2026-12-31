<?php

namespace App\Http\Controllers\Integration;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Integration\Concerns\RespondsWithIntegrationJson;
use Feeder\Core\Enums\IntegrationAuditEventType;
use Feeder\Core\Enums\IntegrationErrorCode;
use Feeder\Core\Enums\IntegrationProvider;
use Feeder\Core\Exceptions\Integration\IntegrationAuthException;
use Feeder\Core\Models\IntegrationClient;
use Feeder\Core\Models\IntegrationGrant;
use Feeder\Core\Services\Integration\IntegrationAuditLogger;
use Feeder\Core\Services\Integration\SelloraCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class IntegrationStockController extends Controller
{
    use RespondsWithIntegrationJson;

    public function __construct(
        private readonly SelloraCatalogService $catalogService,
        private readonly IntegrationAuditLogger $auditLogger,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        /** @var IntegrationGrant $grant */
        $grant = $request->attributes->get('integration_grant');
        /** @var IntegrationClient $client */
        $client = $request->attributes->get('integration_client');

        $raw = (string) $request->query('variant_uuids', '');
        $uuids = array_values(array_filter(array_map('trim', explode(',', $raw))));

        try {
            $stocks = $this->catalogService->stockForVariants($grant, $uuids);
        } catch (IntegrationAuthException $exception) {
            return $this->integrationError($request, $exception->errorCode, $exception->getMessage(), $exception->status);
        } catch (ValidationException $exception) {
            return $this->integrationError(
                $request,
                IntegrationErrorCode::VALIDATION_FAILED,
                'Request validation failed.',
                422,
                $exception->errors(),
            );
        }

        $this->auditLogger->record(
            IntegrationAuditEventType::STOCK_READ,
            IntegrationProvider::tryFrom($grant->providerValue()) ?? IntegrationProvider::BIZBOT,
            clientId: (int) $client->id,
            grantId: (int) $grant->id,
            companyId: (int) $grant->company_id,
            requestId: $this->integrationRequestId($request),
            ip: $request->ip(),
            userAgent: $request->userAgent(),
            meta: ['count' => count($stocks)],
        );

        return $this->integrationSuccess($request, ['stocks' => $stocks]);
    }
}
