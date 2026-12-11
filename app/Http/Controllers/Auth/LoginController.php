<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\Auth\LoginService;
use Feeder\Core\Enums\PortalCode;
use Feeder\Core\Services\Order\CallCenterAgentEligibilityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function __construct(
        private readonly LoginService $loginService,
        private readonly CallCenterAgentEligibilityService $ccaEligibilityService,
    ) {}

    public function create(): View
    {
        return view('pages.auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $user = $this->loginService->login($request, PortalCode::RESELLER);

        $user->loadMissing('company');

        if ($user->company?->isSuspendedForMonthlyOrderTargetFine()) {
            return redirect()->route('compliance.show');
        }

        if ($this->ccaEligibilityService->isEligible($user, (int) $user->company_id)) {
            return redirect()->route('cca.dashboard');
        }

        return redirect()->route('dashboard');
    }
}
