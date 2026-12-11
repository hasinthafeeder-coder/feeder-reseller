<?php

namespace App\Http\Middleware;

use Closure;
use Feeder\Core\Services\Referral\ReferralService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gates reseller registration behind an active referral invitation (?ref=).
 * Reuses ReferralService rules; does not invent a second invitation system.
 */
class EnsureResellerRegistrationInvitation
{
    public const SESSION_KEY = 'reseller_registration_invitation_ref';

    public const REQUEST_ATTRIBUTE = 'reseller_registration_invitation_code';

    public function __construct(
        private readonly ReferralService $referralService,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $provided = $this->extractProvidedCode($request);

        if ($provided === null) {
            return $this->reject($request, 'A valid invitation link is required to register.');
        }

        try {
            $referralCode = $this->referralService->validateCode($provided);
        } catch (ValidationException $exception) {
            $request->session()->forget(self::SESSION_KEY);

            $messages = $exception->errors();
            $message = $messages['ref'][0]
                ?? 'A valid invitation link is required to register.';

            return $this->reject($request, $message);
        }

        $code = (string) $referralCode->code;

        $request->session()->put(self::SESSION_KEY, $code);
        $request->attributes->set(self::REQUEST_ATTRIBUTE, $code);
        $request->merge([
            'ref' => $code,
            'referral_code' => $code,
        ]);

        return $next($request);
    }

    private function extractProvidedCode(Request $request): ?string
    {
        foreach (['ref', 'referral_code'] as $key) {
            $fromQuery = $request->query($key);
            if (is_string($fromQuery) && trim($fromQuery) !== '') {
                return trim($fromQuery);
            }

            $fromInput = $request->input($key);
            if (is_string($fromInput) && trim($fromInput) !== '') {
                return trim($fromInput);
            }
        }

        $fromSession = $request->session()->get(self::SESSION_KEY);
        if (is_string($fromSession) && trim($fromSession) !== '') {
            return trim($fromSession);
        }

        return null;
    }

    private function reject(Request $request, string $message): Response
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'message' => $message,
            ], 403);
        }

        return redirect()
            ->route('login')
            ->with('error', $message);
    }
}
