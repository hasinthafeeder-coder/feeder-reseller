<?php

namespace App\Http\Middleware;

use Closure;
use Feeder\Core\Enums\CompanyStatus;
use Feeder\Core\Enums\UserStatus;
use Feeder\Core\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks suspended reseller portal access except the monthly-fine compliance routes.
 *
 * When the company is suspended specifically for an unpaid monthly order-target fine,
 * the user may reach compliance.* routes only. Unrelated suspensions remain fully blocked.
 */
class EnsureResellerAccountAccessible
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        $user->loadMissing('company');

        $userStatus = $user->status instanceof UserStatus
            ? $user->status
            : UserStatus::tryFrom((string) $user->status);

        $company = $user->company;
        $companyStatus = $company?->status instanceof CompanyStatus
            ? $company->status
            : CompanyStatus::tryFrom((string) ($company?->status ?? ''));

        $isMonthlyFineSuspension = $company !== null
            && $companyStatus === CompanyStatus::SUSPENDED
            && $userStatus === UserStatus::SUSPENDED
            && $company->isSuspendedForMonthlyOrderTargetFine();

        if ($isMonthlyFineSuspension) {
            if ($request->routeIs('compliance.*') || $request->routeIs('logout') || $request->routeIs('files.*')) {
                return $next($request);
            }

            return redirect()->route('compliance.show');
        }

        if ($userStatus !== UserStatus::ACTIVE || $companyStatus !== CompanyStatus::ACTIVE) {
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'identifier' => $companyStatus === CompanyStatus::SUSPENDED
                    || $userStatus === UserStatus::SUSPENDED
                    ? 'Your account has been suspended.'
                    : 'Your account cannot access this portal.',
            ]);
        }

        return $next($request);
    }
}
