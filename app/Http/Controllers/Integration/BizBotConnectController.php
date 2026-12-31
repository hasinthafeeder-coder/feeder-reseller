<?php

namespace App\Http\Controllers\Integration;

use App\Http\Controllers\Controller;
use Feeder\Core\Services\Integration\BizBotGrantAuthorization;
use Feeder\Core\Services\Integration\BizBotGrantService;
use Feeder\Core\Services\Integration\IntegrationResellerCredentialService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BizBotConnectController extends Controller
{
    public function __construct(
        private readonly BizBotGrantAuthorization $authorization,
        private readonly IntegrationResellerCredentialService $credentials,
        private readonly BizBotGrantService $grants,
    ) {}

    public function show(Request $request): View
    {
        $context = $this->authorization->assertCanView($request->user());
        $credential = $this->credentials->findActiveForCompany($context['company']);
        $grant = $this->grants->findActiveForCompany($context['company']);

        return view('pages.integrations.bizbot', [
            'credential' => $credential,
            'grant' => $grant,
            'issuedSecret' => $request->session()->get('bizbot_api_secret'),
            'issuedKey' => $request->session()->get('bizbot_api_key'),
        ]);
    }

    public function issue(Request $request): RedirectResponse
    {
        $result = $this->credentials->issue(
            $request->user(),
            requestId: $request->header('X-Request-Id'),
            ip: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return redirect()
            ->route('integrations.bizbot.show')
            ->with('bizbot_api_key', $result['api_key'])
            ->with('bizbot_api_secret', $result['api_secret'])
            ->with('success', 'BizBot API credentials issued. Copy the secret now; it will not be shown again.');
    }

    public function rotate(Request $request): RedirectResponse
    {
        $result = $this->credentials->rotate(
            $request->user(),
            requestId: $request->header('X-Request-Id'),
            ip: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return redirect()
            ->route('integrations.bizbot.show')
            ->with('bizbot_api_key', $result['api_key'])
            ->with('bizbot_api_secret', $result['api_secret'])
            ->with('success', 'BizBot API secret rotated. Copy the new secret now; it will not be shown again.');
    }

    public function revokeCredentials(Request $request): RedirectResponse
    {
        $this->credentials->revoke(
            $request->user(),
            requestId: $request->header('X-Request-Id'),
            ip: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return redirect()
            ->route('integrations.bizbot.show')
            ->with('success', 'BizBot API credentials revoked.');
    }

    public function revokeGrant(Request $request): RedirectResponse
    {
        $this->grants->revokeByFeederUser(
            $request->user(),
            reason: 'Revoked from reseller portal',
            requestId: $request->header('X-Request-Id'),
            ip: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return redirect()
            ->route('integrations.bizbot.show')
            ->with('success', 'BizBot connection revoked.');
    }
}
