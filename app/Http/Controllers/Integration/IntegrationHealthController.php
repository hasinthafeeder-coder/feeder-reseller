<?php

namespace App\Http\Controllers\Integration;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Integration\Concerns\RespondsWithIntegrationJson;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IntegrationHealthController extends Controller
{
    use RespondsWithIntegrationJson;

    public function __invoke(Request $request): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'service' => 'feeder-integration',
            'time' => now()->utc()->toIso8601String(),
        ]);
    }
}
