<?php

namespace App\Http\Controllers\Integration;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Integration\Concerns\RespondsWithIntegrationJson;
use Feeder\Core\Enums\IntegrationAuditEventType;
use Feeder\Core\Enums\IntegrationErrorCode;
use Feeder\Core\Enums\IntegrationProvider;
use Feeder\Core\Exceptions\Integration\IntegrationAuthException;
use Feeder\Core\Exceptions\Integration\IntegrationOrderException;
use Feeder\Core\Models\IntegrationClient;
use Feeder\Core\Models\IntegrationGrant;
use Feeder\Core\Services\Integration\IntegrationAuditLogger;
use Feeder\Core\Services\Integration\IntegrationOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IntegrationOrderController extends Controller
{
    use RespondsWithIntegrationJson;

    public function __construct(
        private readonly IntegrationOrderService $orderService,
        private readonly IntegrationAuditLogger $auditLogger,
    ) {}

    public function store(Request $request): JsonResponse
    {
        /** @var IntegrationGrant $grant */
        $grant = $request->attributes->get('integration_grant');
        /** @var IntegrationClient $client */
        $client = $request->attributes->get('integration_client');

        $idempotencyKey = trim((string) ($request->header('Idempotency-Key') ?: $request->input('idempotency_key', '')));

        try {
            $result = $this->orderService->create($grant, $request->all(), $idempotencyKey);
        } catch (IntegrationAuthException $exception) {
            return $this->integrationError($request, $exception->errorCode, $exception->getMessage(), $exception->status);
        } catch (IntegrationOrderException $exception) {
            return $this->integrationError(
                $request,
                $exception->errorCode,
                $exception->getMessage(),
                $exception->status,
                $exception->details,
            );
        }

        $this->auditLogger->record(
            IntegrationAuditEventType::ORDER_CREATED,
            IntegrationProvider::tryFrom($grant->providerValue()) ?? IntegrationProvider::BIZBOT,
            clientId: (int) $client->id,
            grantId: (int) $grant->id,
            companyId: (int) $grant->company_id,
            requestId: $this->integrationRequestId($request),
            ip: $request->ip(),
            userAgent: $request->userAgent(),
            meta: [
                'order_uuid' => $result['order']['order_uuid'] ?? null,
                'replayed' => $result['replayed'],
            ],
        );

        return $this->integrationSuccess(
            $request,
            $result['order'],
            $result['replayed'] ? 200 : 201,
        );
    }

    public function show(Request $request, string $orderUuid): JsonResponse
    {
        /** @var IntegrationGrant $grant */
        $grant = $request->attributes->get('integration_grant');
        /** @var IntegrationClient $client */
        $client = $request->attributes->get('integration_client');

        try {
            $order = $this->orderService->find($grant, $orderUuid);
        } catch (IntegrationOrderException $exception) {
            return $this->integrationError(
                $request,
                $exception->errorCode,
                $exception->getMessage(),
                $exception->status,
                $exception->details,
            );
        }

        $this->auditLogger->record(
            IntegrationAuditEventType::ORDER_READ,
            IntegrationProvider::tryFrom($grant->providerValue()) ?? IntegrationProvider::BIZBOT,
            clientId: (int) $client->id,
            grantId: (int) $grant->id,
            companyId: (int) $grant->company_id,
            requestId: $this->integrationRequestId($request),
            ip: $request->ip(),
            userAgent: $request->userAgent(),
            meta: ['order_uuid' => $orderUuid, 'action' => 'show'],
        );

        return $this->integrationSuccess($request, $order);
    }

    public function index(Request $request): JsonResponse
    {
        /** @var IntegrationGrant $grant */
        $grant = $request->attributes->get('integration_grant');
        /** @var IntegrationClient $client */
        $client = $request->attributes->get('integration_client');

        try {
            $result = $this->orderService->listUpdatedSince($grant, [
                'page' => $request->query('page'),
                'per_page' => $request->query('per_page'),
                'updated_since' => $request->query('updated_since'),
            ]);
        } catch (IntegrationOrderException $exception) {
            return $this->integrationError(
                $request,
                $exception->errorCode,
                $exception->getMessage(),
                $exception->status,
                $exception->details,
            );
        }

        $this->auditLogger->record(
            IntegrationAuditEventType::ORDER_READ,
            IntegrationProvider::tryFrom($grant->providerValue()) ?? IntegrationProvider::BIZBOT,
            clientId: (int) $client->id,
            grantId: (int) $grant->id,
            companyId: (int) $grant->company_id,
            requestId: $this->integrationRequestId($request),
            ip: $request->ip(),
            userAgent: $request->userAgent(),
            meta: [
                'action' => 'list',
                'page' => $result['pagination']['page'],
                'total' => $result['pagination']['total'],
            ],
        );

        return $this->integrationSuccess(
            $request,
            ['orders' => $result['items']],
            meta: ['pagination' => $result['pagination']],
        );
    }
}
