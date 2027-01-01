<?php

namespace App\Http\Controllers\Integration;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Integration\Concerns\RespondsWithIntegrationJson;
use App\Services\FileServer\FileProxyService;
use Feeder\Core\Enums\IntegrationAuditEventType;
use Feeder\Core\Enums\IntegrationErrorCode;
use Feeder\Core\Enums\IntegrationProvider;
use Feeder\Core\Exceptions\Integration\IntegrationAuthException;
use Feeder\Core\Models\IntegrationClient;
use Feeder\Core\Models\IntegrationGrant;
use Feeder\Core\Services\Integration\IntegrationAuditLogger;
use Feeder\Core\Services\Integration\SelloraCatalogService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class IntegrationFileController extends Controller
{
    use RespondsWithIntegrationJson;

    public function __construct(
        private readonly SelloraCatalogService $catalogService,
        private readonly FileProxyService $fileProxyService,
        private readonly IntegrationAuditLogger $auditLogger,
    ) {}

    public function __invoke(Request $request, string $fileUuid): Response
    {
        /** @var IntegrationGrant $grant */
        $grant = $request->attributes->get('integration_grant');
        /** @var IntegrationClient $client */
        $client = $request->attributes->get('integration_client');

        try {
            $allowed = $this->catalogService->fileBelongsToCatalog($grant, $fileUuid);
        } catch (IntegrationAuthException $exception) {
            return $this->integrationError($request, $exception->errorCode, $exception->getMessage(), $exception->status);
        }

        if (! $allowed) {
            return $this->integrationError(
                $request,
                IntegrationErrorCode::NOT_FOUND,
                'File is not available in the granted catalog.',
                404,
            );
        }

        try {
            $response = $this->fileProxyService->view($fileUuid);
        } catch (HttpExceptionInterface $exception) {
            if ($exception->getStatusCode() === 404) {
                return $this->integrationError(
                    $request,
                    IntegrationErrorCode::NOT_FOUND,
                    'File is not available in the granted catalog.',
                    404,
                );
            }

            return $this->integrationError(
                $request,
                IntegrationErrorCode::NOT_READY,
                'The file service is unavailable.',
                503,
            );
        } catch (Throwable) {
            return $this->integrationError(
                $request,
                IntegrationErrorCode::NOT_READY,
                'The file service is unavailable.',
                503,
            );
        }

        $this->auditLogger->record(
            IntegrationAuditEventType::FILE_READ,
            IntegrationProvider::tryFrom($grant->providerValue()) ?? IntegrationProvider::BIZBOT,
            clientId: (int) $client->id,
            grantId: (int) $grant->id,
            companyId: (int) $grant->company_id,
            requestId: $this->integrationRequestId($request),
            ip: $request->ip(),
            userAgent: $request->userAgent(),
            meta: ['file_uuid' => $fileUuid],
        );

        return $response;
    }
}
