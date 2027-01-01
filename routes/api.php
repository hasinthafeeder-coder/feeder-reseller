<?php

use App\Http\Controllers\Integration\IntegrationCityController;
use App\Http\Controllers\Integration\IntegrationCompanyController;
use App\Http\Controllers\Integration\IntegrationCredentialExchangeController;
use App\Http\Controllers\Integration\IntegrationEligibilityController;
use App\Http\Controllers\Integration\IntegrationFileController;
use App\Http\Controllers\Integration\IntegrationGrantController;
use App\Http\Controllers\Integration\IntegrationHealthController;
use App\Http\Controllers\Integration\IntegrationOrderController;
use App\Http\Controllers\Integration\IntegrationProductController;
use App\Http\Controllers\Integration\IntegrationReadyController;
use App\Http\Controllers\Integration\IntegrationStockController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Feeder Integration API (Sellora + BizBot)
|--------------------------------------------------------------------------
|
| Isolated additive surface. Does not use session auth, file-server keys,
| or existing portal middleware groups. Hosted on this Laravel app under
| /api/integration/v1 — hostname is an ops concern.
|
*/

Route::prefix('integration/v1')->name('integration.v1.')->middleware([
    'integration.feature_enabled',
])->group(function () {
    Route::get('/health', IntegrationHealthController::class)
        ->middleware('throttle:integration-health')
        ->name('health');

    Route::middleware([
        'throttle:integration',
        'integration.service_auth',
    ])->group(function () {
        Route::get('/ready', IntegrationReadyController::class)->name('ready');

        Route::post('/credentials/exchange', IntegrationCredentialExchangeController::class)
            ->name('credentials.exchange');

        Route::middleware(['integration.grant_auth', 'integration.grant_throttle'])->group(function () {
            Route::get('/company', IntegrationCompanyController::class)
                ->middleware('integration.grant_auth:business:read')
                ->name('company');
            Route::get('/grants/current', [IntegrationGrantController::class, 'current'])
                ->middleware('integration.grant_auth:grant:read')
                ->name('grants.current');
            Route::get('/eligibility', IntegrationEligibilityController::class)
                ->middleware('integration.grant_auth:eligibility:read')
                ->name('eligibility');
            Route::get('/products', [IntegrationProductController::class, 'index'])
                ->middleware('integration.grant_auth:catalog:read')
                ->name('products.index');
            Route::get('/products/{productUuid}', [IntegrationProductController::class, 'show'])
                ->middleware('integration.grant_auth:catalog:read')
                ->where('productUuid', '[A-Za-z0-9\\-]{8,64}')
                ->name('products.show');
            Route::get('/stock', IntegrationStockController::class)
                ->middleware('integration.grant_auth:stock:read')
                ->name('stock');
            Route::get('/cities', IntegrationCityController::class)
                ->middleware('integration.grant_auth:catalog:read')
                ->name('cities');
            Route::get('/files/{fileUuid}', IntegrationFileController::class)
                ->middleware('integration.grant_auth:catalog:read')
                ->where('fileUuid', '[A-Za-z0-9\\-]{8,64}')
                ->name('files.show');
            Route::post('/orders', [IntegrationOrderController::class, 'store'])
                ->middleware('integration.grant_auth:orders:write')
                ->name('orders.store');
            Route::get('/orders', [IntegrationOrderController::class, 'index'])
                ->middleware('integration.grant_auth:orders:read')
                ->name('orders.index');
            Route::get('/orders/{orderUuid}', [IntegrationOrderController::class, 'show'])
                ->middleware('integration.grant_auth:orders:read')
                ->where('orderUuid', '[A-Za-z0-9\\-]{8,64}')
                ->name('orders.show');
        });

        // allow_revoked enables idempotent Sellora self-revoke without reopening other endpoints.
        Route::post('/grants/revoke', [IntegrationGrantController::class, 'revoke'])
            ->middleware(['integration.grant_auth:allow_revoked,grant:revoke', 'integration.grant_throttle'])
            ->name('grants.revoke');
    });
});
