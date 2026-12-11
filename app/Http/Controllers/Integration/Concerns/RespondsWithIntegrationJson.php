<?php

namespace App\Http\Controllers\Integration\Concerns;

use Feeder\Core\Enums\IntegrationErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

trait RespondsWithIntegrationJson
{
    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $meta
     */
    protected function integrationSuccess(Request $request, array $data, int $status = 200, array $meta = []): JsonResponse
    {
        return response()->json([
            'data' => $data,
            'meta' => array_merge([
                'request_id' => $this->integrationRequestId($request),
            ], $meta),
        ], $status);
    }

    /**
     * @param  array<string, mixed>  $details
     */
    protected function integrationError(
        Request $request,
        IntegrationErrorCode|string $code,
        string $message,
        int $status = 400,
        array $details = [],
    ): JsonResponse {
        $codeValue = $code instanceof IntegrationErrorCode ? $code->value : $code;

        return response()->json([
            'error' => [
                'code' => $codeValue,
                'message' => $message,
                'details' => (object) $details,
            ],
            'meta' => [
                'request_id' => $this->integrationRequestId($request),
            ],
        ], $status);
    }

    protected function integrationRequestId(Request $request): string
    {
        $existing = $request->attributes->get('integration_request_id');
        if (is_string($existing) && $existing !== '') {
            return $existing;
        }

        $id = 'req_'.bin2hex(random_bytes(8));
        $request->attributes->set('integration_request_id', $id);

        return $id;
    }
}
