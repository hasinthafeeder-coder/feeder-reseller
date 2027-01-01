<?php

namespace App\Services\Auth;

use Feeder\Core\Enums\PortalCode;
use Feeder\Core\Models\User;
use Feeder\Core\Services\Auth\PasswordResetOtpService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class PasswordResetService
{
    public function __construct(
        private readonly PasswordResetOtpService $otpService,
    ) {}

    public function sendOtp(string $phone, ?string $clientIp = null): array
    {
        $this->findUser($phone);

        return $this->otpService->issueAndSend(PortalCode::RESELLER->value, $phone, $clientIp);
    }

    public function verifyOtp(string $phone, string $otp): bool
    {
        return $this->otpService->verify(PortalCode::RESELLER->value, $phone, $otp);
    }

    public function resetPassword(string $phone, string $password): void
    {
        $this->endureOtpVerified($phone);

        $user = $this->findUser($phone);

        $user->update([
            'password' => Hash::make($password),
        ]);

        $this->clear($phone);
    }

    public function endureOtpVerified(string $phone): void
    {
        $this->otpService->assertVerified(PortalCode::RESELLER->value, $phone);
    }

    private function findUser(string $phone): User
    {
        $user = User::query()
            ->where('phone', $phone)
            ->whereHas('company.portal', function ($query): void {
                $query->where('code', PortalCode::RESELLER->value);
            })
            ->first();

        if (! $user) {
            throw ValidationException::withMessages([
                'phone' => 'No user found with the provided phone number. Please Register first.',
            ]);
        }

        return $user;
    }

    public function clear(string $phone): void
    {
        $this->otpService->clear(PortalCode::RESELLER->value, $phone);
    }
}
