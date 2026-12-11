<?php

namespace App\Services\Registration;

use Feeder\Core\Enums\PortalCode;
use Feeder\Core\Services\Otp\RegistrationOtpChallengeService;

class RegistrationOtpService
{
    public function __construct(
        private readonly RegistrationOtpChallengeService $challengeService,
    ) {}

    /**
     * @return array{expires_in: int, resend_available_in: int}
     */
    public function sendOtp(string $phone, ?string $isoCode = null, ?string $clientIp = null): array
    {
        return $this->challengeService->issueAndSend(
            portal: $this->portal(),
            normalizedPhone: $phone,
            isoCode: $isoCode ?? 'LK',
            clientIp: $clientIp,
        );
    }

    public function verifyOtp(string $phone, string $otp, ?string $clientIp = null): bool
    {
        return $this->challengeService->verify(
            portal: $this->portal(),
            normalizedPhone: $phone,
            otp: $otp,
            clientIp: $clientIp,
        );
    }

    public function isPhoneVerified(string $phone): bool
    {
        return $this->challengeService->isVerified($this->portal(), $phone);
    }

    public function clear(string $phone): void
    {
        $this->challengeService->consumeVerified($this->portal(), $phone);
    }

    public function cooldownRemainingSeconds(string $phone): int
    {
        return $this->challengeService->cooldownRemainingSeconds($this->portal(), $phone);
    }

    private function portal(): string
    {
        return strtolower(PortalCode::RESELLER->value);
    }
}
