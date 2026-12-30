<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use App\Support\Navbar\AuthenticatedNavbarIdentity;
use Illuminate\Support\ServiceProvider;
use Feeder\Core\Authorization\Services\MenuService;
use Illuminate\Support\Facades\View;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureIntegrationRateLimiting();

        View::composer('layout_main.app', function ($view) {
            $user = auth()->user();

            $menu = $user
                ? app(MenuService::class)->getForUser($user)
                : new \Feeder\Core\Authorization\Menu\Menu();

            $view->with('menu', $menu);
            $view->with(
                'navbarIdentity',
                app(AuthenticatedNavbarIdentity::class)->forUser($user),
            );
        });
    }

    private function configureIntegrationRateLimiting(): void
    {
        RateLimiter::for('integration', function (Request $request) {
            $perMinute = max(1, (int) config('feeder.integration.rate_limit_per_minute', 120));
            $clientId = (string) $request->header('X-Feeder-Client-Id', '');
            $key = $clientId !== '' ? 'integration-client:'.$clientId : 'integration-ip:'.$request->ip();

            return Limit::perMinute($perMinute)->by($key);
        });

        RateLimiter::for('integration-health', function (Request $request) {
            return Limit::perMinute(60)->by('integration-health:'.$request->ip());
        });
    }
}
