<?php

use App\Http\Controllers\Integration\IntegrationCompanyController;
use App\Http\Controllers\Integration\IntegrationEligibilityController;
use App\Http\Controllers\Integration\IntegrationGrantController;
use App\Http\Controllers\Integration\IntegrationHealthController;
use App\Http\Controllers\Integration\IntegrationProductController;
use App\Http\Controllers\Integration\IntegrationReadyController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Feeder Integration API (Sellora)
|--------------------------------------------------------------------------
|
| Isolated additive surface. Does not use session auth, file-server keys,
| or existing portal middleware groups. Hosted on this Laravel app under
| /api/integration/v1 — hostname is an ops concern.
|
*/

Route::prefix('integration/v1')->name('integration.v1.')->group(function () {
    Route::get('/health', IntegrationHealthController::class)
        ->middleware('throttle:integration-health')
        ->name('health');

    Route::middleware([
        'throttle:integration',
        'integration.service_auth',
    ])->group(function () {
        Route::get('/ready', IntegrationReadyController::class)->name('ready');

        Route::middleware('integration.grant_auth')->group(function () {
            Route::get('/company', IntegrationCompanyController::class)->name('company');
            Route::get('/grants/current', [IntegrationGrantController::class, 'current'])->name('grants.current');
            Route::get('/eligibility', IntegrationEligibilityController::class)->name('eligibility');
            Route::get('/products', [IntegrationProductController::class, 'index'])->name('products.index');
            Route::get('/products/{productUuid}', [IntegrationProductController::class, 'show'])
                ->where('productUuid', '[A-Za-z0-9\\-]{8,64}')
                ->name('products.show');
        });

        // allow_revoked enables idempotent Sellora self-revoke without reopening other endpoints.
        Route::post('/grants/revoke', [IntegrationGrantController::class, 'revoke'])
            ->middleware('integration.grant_auth:allow_revoked')
            ->name('grants.revoke');
    });
});
