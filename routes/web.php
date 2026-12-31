<?php

use App\Http\Controllers\CallCenter\AgentUiController;
use App\Http\Controllers\Compliance\MonthlyOrderTargetComplianceController;
use App\Http\Controllers\CourierTicket\OrderFollowUpController;
use App\Http\Controllers\Dashboard\CcaDashboardController;
use App\Http\Controllers\Dashboard\CourierPerformanceController;
use App\Http\Controllers\Dashboard\SellersLeaderboardController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DashboardTotalSalesController;
use App\Http\Controllers\Finance\FinancialOverviewController;
use App\Http\Controllers\FileProxyController;
use App\Http\Controllers\Integration\BizBotConnectController;
use App\Http\Controllers\Integration\SelloraConnectController;
use App\Http\Controllers\Meeting\MeetingController;
use App\Http\Controllers\Notification\NotificationController;
use App\Http\Controllers\Notification\NotificationLiveController;
use App\Http\Controllers\Product\ProductController;
use App\Http\Controllers\Product\StorefrontProductLinkController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Team\TeamTreeController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware(['auth', 'reseller.account.accessible'])->group(function () {
    Route::get('/compliance/monthly-order-target', [MonthlyOrderTargetComplianceController::class, 'show'])
        ->name('compliance.show');
    Route::post('/compliance/monthly-order-target/receipt', [MonthlyOrderTargetComplianceController::class, 'upload'])
        ->name('compliance.upload');

    Route::get('/main/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/call-center/dashboard', CcaDashboardController::class)->name('cca.dashboard');
    Route::get('/main/dashboard/total-sales', DashboardTotalSalesController::class)
        ->name('dashboard.total-sales');
    Route::get('/main/dashboard/sellers-leaderboard', SellersLeaderboardController::class)
        ->middleware('permission:dashboard.view')
        ->name('dashboard.sellers-leaderboard');
    Route::get('/main/dashboard/courier-performance', CourierPerformanceController::class)
        ->middleware('permission:dashboard.view')
        ->name('dashboard.courier-performance');

    Route::prefix('notifications')
        ->name('notifications.')
        ->middleware('permission:notifications.view')
        ->group(function () {
            Route::get('/', [NotificationController::class, 'index'])
                ->name('index');

            Route::get('/live', NotificationLiveController::class)
                ->name('live');

            Route::get('/{notification}', [NotificationController::class, 'show'])
                ->where('notification', '[A-Za-z0-9]+')
                ->name('show');

            Route::post('/{notification}/read', [NotificationController::class, 'markRead'])
                ->where('notification', '[A-Za-z0-9]+')
                ->name('read');
        });

    Route::prefix('meetings')
        ->name('meetings.')
        ->middleware('permission:meetings.view')
        ->group(function () {
            Route::get('/', [MeetingController::class, 'index'])
                ->name('index');

            Route::get('/{meeting}/qr-download', [MeetingController::class, 'downloadQr'])
                ->where('meeting', '[A-Za-z0-9]+')
                ->name('qr.download');

            Route::get('/{meeting}', [MeetingController::class, 'show'])
                ->where('meeting', '[A-Za-z0-9]+')
                ->name('show');
        });

    Route::prefix('team-structure')
        ->middleware('permission:team.structure.view')
        ->group(function () {
            Route::get('/', [TeamTreeController::class, 'index'])
                ->name('team.structure');

            Route::get('/root', [TeamTreeController::class, 'root'])
                ->name('team.structure.root');

            Route::get('/search', [TeamTreeController::class, 'search'])
                ->name('team.structure.search');

            Route::get('/nodes/{user}/children', [TeamTreeController::class, 'children'])
                ->name('team.structure.children');

            Route::get('/nodes/{user}/path', [TeamTreeController::class, 'path'])
                ->name('team.structure.path');
        });

    Route::get('/files/{uuid}/thumbnail/{size?}', [FileProxyController::class, 'thumbnail'])
        ->where([
            'uuid' => '[A-Za-z0-9]+',
            'size' => 'sm|md|lg',
        ])
        ->name('files.thumbnail');

    Route::get('/files/{uuid}/view', [FileProxyController::class, 'view'])
        ->where('uuid', '[A-Za-z0-9]+')
        ->name('files.view');

    Route::get('/files/{uuid}/download', [FileProxyController::class, 'download'])
        ->where('uuid', '[A-Za-z0-9]+')
        ->name('files.download');

    /*
    |--------------------------------------------------------------------------
    | Call Center Agents
    | List / Profile are production reads (O1.4-D1).
    | Create is a production write (O1.4-D2).
    | Edit is a production write (O1.4-D3).
    | Activate / Deactivate are production writes (O1.4-D4).
    | Commission update is a production write (O1.4-D5-A).
    | Permission update is a production write (O1.4-D5-B).
    |--------------------------------------------------------------------------
    */
    Route::prefix('call-center/agents')->group(function () {
        Route::get('/', [AgentUiController::class, 'index'])
            ->middleware('permission:call_center.agents.view')
            ->name('ui.call-center.agents.index');

        Route::get('/create', [AgentUiController::class, 'create'])
            ->middleware('permission:call_center.agents.create')
            ->name('ui.call-center.agents.create');

        Route::post('/', [AgentUiController::class, 'store'])
            ->middleware('permission:call_center.agents.create')
            ->name('ui.call-center.agents.store');

        Route::get('/{agent}', [AgentUiController::class, 'show'])
            ->middleware('permission:call_center.agents.view')
            ->where('agent', '[A-Za-z0-9-]+')
            ->name('ui.call-center.agents.show');

        Route::get('/{agent}/edit', [AgentUiController::class, 'edit'])
            ->middleware('permission:call_center.agents.update')
            ->where('agent', '[A-Za-z0-9-]+')
            ->name('ui.call-center.agents.edit');

        Route::match(['put', 'patch'], '/{agent}', [AgentUiController::class, 'update'])
            ->middleware('permission:call_center.agents.update')
            ->where('agent', '[A-Za-z0-9-]+')
            ->name('ui.call-center.agents.update');

        Route::post('/{agent}/activate', [AgentUiController::class, 'activate'])
            ->middleware('permission:call_center.agents.activate')
            ->where('agent', '[A-Za-z0-9-]+')
            ->name('ui.call-center.agents.activate');

        Route::post('/{agent}/deactivate', [AgentUiController::class, 'deactivate'])
            ->middleware('permission:call_center.agents.deactivate')
            ->where('agent', '[A-Za-z0-9-]+')
            ->name('ui.call-center.agents.deactivate');

        Route::post('/{agent}/commission', [AgentUiController::class, 'updateCommission'])
            ->middleware('permission:call_center.agents.commission.update')
            ->where('agent', '[A-Za-z0-9-]+')
            ->name('ui.call-center.agents.commission.update');

        Route::post('/{agent}/permissions', [AgentUiController::class, 'updatePermissions'])
            ->middleware('permission:call_center.agents.permissions.update')
            ->where('agent', '[A-Za-z0-9-]+')
            ->name('ui.call-center.agents.permissions.update');
    });

    Route::get('/products', [ProductController::class, 'index'])
        ->middleware('permission:products.view')
        ->name('products.index');

    Route::get('/products/{product}', [ProductController::class, 'show'])
        ->middleware('permission:products.view')
        ->name('products.show');

    Route::get('/products/{product}/details', [ProductController::class, 'show'])
        ->middleware('permission:products.view')
        ->name('products.details');

    Route::post('/products/{product}/storefront-link', [StorefrontProductLinkController::class, 'store'])
        ->middleware('permission:products.view')
        ->name('products.storefront-link.generate');

    Route::post('/products/{product}/storefront-link/price', [StorefrontProductLinkController::class, 'updatePrice'])
        ->middleware('permission:products.view')
        ->name('products.storefront-link.price.update');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('/finance/overview', [FinancialOverviewController::class, 'index'])
        ->middleware('permission:dashboard.view')
        ->name('finance.overview');

    /*
    |--------------------------------------------------------------------------
    | Sellora integration (session + CSRF). Additive; does not change existing
    | portal auth. Manage permission OR company owner may connect/revoke.
    |--------------------------------------------------------------------------
    */
    Route::prefix('integrations/sellora')
        ->name('integrations.sellora.')
        ->group(function () {
            Route::get('/status', [SelloraConnectController::class, 'status'])
                ->name('status');

            Route::post('/connect', [SelloraConnectController::class, 'connect'])
                ->name('connect');

            Route::post('/revoke', [SelloraConnectController::class, 'revoke'])
                ->name('revoke');
        });

    Route::prefix('integrations/bizbot')
        ->name('integrations.bizbot.')
        ->group(function () {
            Route::get('/', [BizBotConnectController::class, 'show'])->name('show');
            Route::post('/issue', [BizBotConnectController::class, 'issue'])->name('issue');
            Route::post('/rotate', [BizBotConnectController::class, 'rotate'])->name('rotate');
            Route::post('/revoke-credentials', [BizBotConnectController::class, 'revokeCredentials'])->name('revoke-credentials');
            Route::post('/revoke-grant', [BizBotConnectController::class, 'revokeGrant'])->name('revoke-grant');
        });

    require __DIR__ . '/settlements.php';
    require __DIR__ . '/orders.php';

    // Order Follow-ups & Courier Dispute Tickets
    Route::prefix('order-follow-ups')->name('order-follow-ups.')->group(function () {
        Route::get('/', [OrderFollowUpController::class, 'index'])
            ->middleware('permission:courier_tickets.view')
            ->name('index');

        Route::get('/orders/{order}/report', [OrderFollowUpController::class, 'create'])
            ->middleware('permission:courier_tickets.create')
            ->where('order', '[A-Za-z0-9-]+')
            ->name('create');

        Route::post('/orders/{order}/report', [OrderFollowUpController::class, 'store'])
            ->middleware('permission:courier_tickets.create')
            ->where('order', '[A-Za-z0-9-]+')
            ->name('store');

        Route::get('/{ticket}', [OrderFollowUpController::class, 'show'])
            ->middleware('permission:courier_tickets.view')
            ->where('ticket', '[A-Za-z0-9-]+')
            ->name('show');

        Route::post('/{ticket}/comments', [OrderFollowUpController::class, 'storeComment'])
            ->middleware('permission:courier_tickets.respond')
            ->where('ticket', '[A-Za-z0-9-]+')
            ->name('comments.store');

        Route::post('/{ticket}/accept-resolution', [OrderFollowUpController::class, 'acceptResolution'])
            ->middleware('permission:courier_tickets.respond')
            ->where('ticket', '[A-Za-z0-9-]+')
            ->name('accept-resolution');

        Route::post('/{ticket}/reopen', [OrderFollowUpController::class, 'reopen'])
            ->middleware('permission:courier_tickets.respond')
            ->where('ticket', '[A-Za-z0-9-]+')
            ->name('reopen');

        Route::get('/{ticket}/attachments/{attachment}', [OrderFollowUpController::class, 'showAttachment'])
            ->middleware('permission:courier_tickets.view')
            ->where(['ticket' => '[A-Za-z0-9-]+', 'attachment' => '[A-Za-z0-9-]+'])
            ->name('attachments.show');
    });
});

require __DIR__ . '/registration.php';
require __DIR__ . '/auth.php';
