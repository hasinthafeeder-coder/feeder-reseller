<?php

namespace App\Http\Controllers\Integration;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Integration\Concerns\RespondsWithIntegrationJson;
use Feeder\Core\Enums\IntegrationAuditEventType;
use Feeder\Core\Enums\IntegrationErrorCode;
use Feeder\Core\Enums\IntegrationProvider;
use Feeder\Core\Models\IntegrationClient;
use Feeder\Core\Services\Integration\IntegrationAuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class IntegrationReadyController extends Controller
{
    use RespondsWithIntegrationJson;

    public function __construct(
        private readonly IntegrationAuditLogger $auditLogger,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $checks = [
            'database' => 'ok',
            'environment_namespace' => 'ok',
        ];

        $ready = true;

        $namespace = (string) config('feeder.integration.environment_namespace', '');
        if ($namespace === '') {
            $checks['environment_namespace'] = 'missing';
            $ready = false;
        }

        try {
            DB::connection()->getPdo();
            DB::select('select 1 as ok');
        } catch (Throwable) {
            $checks['database'] = 'unavailable';
            $ready = false;
        }

        /** @var IntegrationClient|null $client */
        $client = $request->attributes->get('integration_client');

        if ($client instanceof IntegrationClient) {
            $this->auditLogger->record(
                IntegrationAuditEventType::READY_CHECKED,
                IntegrationProvider::SELLORA,
                clientId: (int) $client->id,
                requestId: $this->integrationRequestId($request),
                ip: $request->ip(),
                userAgent: $request->userAgent(),
                meta: [
                    'ready' => $ready,
                ],
            );
        }

        if (! $ready) {
            return $this->integrationError(
                $request,
                IntegrationErrorCode::NOT_READY,
                'Integration dependencies are not ready.',
                503,
                ['checks' => $checks],
            );
        }

        return response()->json([
            'status' => 'ready',
            'checks' => $checks,
            'meta' => [
                'request_id' => $this->integrationRequestId($request),
            ],
        ]);
    }
}
