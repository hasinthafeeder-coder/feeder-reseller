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

class IntegrationProductController extends Controller
{
    use RespondsWithIntegrationJson;

    public function __construct(
        private readonly SelloraCatalogService $catalogService,
        private readonly IntegrationAuditLogger $auditLogger,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        /** @var IntegrationGrant $grant */
        $grant = $request->attributes->get('integration_grant');
        /** @var IntegrationClient $client */
        $client = $request->attributes->get('integration_client');

        try {
            $result = $this->catalogService->listProducts($grant, [
                'page' => $request->query('page'),
                'per_page' => $request->query('per_page'),
                'search' => $request->query('search'),
                'updated_since' => $request->query('updated_since'),
            ]);
        } catch (IntegrationAuthException $exception) {
            return $this->integrationError(
                $request,
                $exception->errorCode,
                $exception->getMessage(),
                $exception->status,
            );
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
            IntegrationAuditEventType::CATALOG_READ,
            IntegrationProvider::SELLORA,
            clientId: (int) $client->id,
            grantId: (int) $grant->id,
            companyId: (int) $grant->company_id,
            requestId: $this->integrationRequestId($request),
            ip: $request->ip(),
            userAgent: $request->userAgent(),
            meta: [
                'action' => 'list',
                'page' => $result['pagination']['page'],
                'per_page' => $result['pagination']['per_page'],
                'total' => $result['pagination']['total'],
            ],
        );

        return $this->integrationSuccess(
            $request,
            [
                'products' => $result['items'],
            ],
            meta: [
                'pagination' => $result['pagination'],
                'price_source' => $result['price_source'] ?? 'ResellerProductPricing::defaultCustomerUnitPrice',
                'catalog_boundary' => $result['catalog_boundary'] ?? 'reseller_portal_sellable',
                'stock_exposed' => (bool) ($result['stock_exposed'] ?? false),
            ],
        );
    }

    public function show(Request $request, string $productUuid): JsonResponse
    {
        /** @var IntegrationGrant $grant */
        $grant = $request->attributes->get('integration_grant');
        /** @var IntegrationClient $client */
        $client = $request->attributes->get('integration_client');

        try {
            $product = $this->catalogService->findProduct($grant, $productUuid);
        } catch (IntegrationAuthException $exception) {
            return $this->integrationError(
                $request,
                $exception->errorCode,
                $exception->getMessage(),
                $exception->status,
            );
        } catch (ValidationException $exception) {
            return $this->integrationError(
                $request,
                IntegrationErrorCode::VALIDATION_FAILED,
                'Request validation failed.',
                422,
                $exception->errors(),
            );
        }

        if ($product === null) {
            return $this->integrationError(
                $request,
                $grant->hasScope('stock:read') ? IntegrationErrorCode::NOT_FOUND : IntegrationErrorCode::FORBIDDEN,
                'Product is not available in the granted catalog.',
                404,
            );
        }

        $this->auditLogger->record(
            IntegrationAuditEventType::CATALOG_READ,
            IntegrationProvider::SELLORA,
            clientId: (int) $client->id,
            grantId: (int) $grant->id,
            companyId: (int) $grant->company_id,
            requestId: $this->integrationRequestId($request),
            ip: $request->ip(),
            userAgent: $request->userAgent(),
            meta: [
                'action' => 'show',
                'product_uuid' => $product['product_uuid'] ?? $productUuid,
            ],
        );

        return $this->integrationSuccess(
            $request,
            $product,
            meta: [
                'price_source' => $grant->hasScope('stock:read')
                    ? 'storefront_link|locked|suggested_min'
                    : 'ResellerProductPricing::defaultCustomerUnitPrice',
                'catalog_boundary' => $grant->hasScope('stock:read') ? 'assigned' : 'reseller_portal_sellable',
                'stock_exposed' => $grant->hasScope('stock:read'),
            ],
        );
    }
}
