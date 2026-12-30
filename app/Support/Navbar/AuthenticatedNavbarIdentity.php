<?php

namespace App\Support\Navbar;

use Feeder\Core\Models\User;
use Illuminate\Support\Facades\Route;

final class AuthenticatedNavbarIdentity
{
    /**
     * @return array{company_name: string, user_name: string, logo_url: string, logo_alt: string}
     */
    public function forUser(?User $user): array
    {
        $fallbackLogo = asset('assets/images/profile.jpg');

        if ($user === null) {
            return $this->emptyIdentity($fallbackLogo);
        }

        $user->loadMissing(['company', 'profile']);

        $company = $user->company;
        if ($company !== null && (int) $company->id !== (int) $user->company_id) {
            $company = null;
        }

        $companyName = trim((string) ($company?->name ?? ''));
        $userName = $this->resolveUserName($user);
        $logoUuid = trim((string) ($company?->logo_uuid ?? ''));
        $logoUrl = $fallbackLogo;

        if ($logoUuid !== '' && Route::has('files.thumbnail')) {
            $logoUrl = route('files.thumbnail', [
                'uuid' => $logoUuid,
                'size' => 'md',
            ]);
        }

        return [
            'company_name' => $companyName,
            'user_name' => $userName,
            'logo_url' => $logoUrl,
            'logo_alt' => $companyName !== '' ? $companyName.' logo' : 'Company logo',
        ];
    }

    /**
     * @return array{company_name: string, user_name: string, logo_url: string, logo_alt: string}
     */
    private function emptyIdentity(string $fallbackLogo): array
    {
        return [
            'company_name' => '',
            'user_name' => '',
            'logo_url' => $fallbackLogo,
            'logo_alt' => 'Company logo',
        ];
    }

    private function resolveUserName(User $user): string
    {
        $userName = trim(implode(' ', array_filter([
            trim((string) ($user->profile?->first_name ?? '')),
            trim((string) ($user->profile?->last_name ?? '')),
        ], static fn (string $part): bool => $part !== '')));

        if ($userName !== '') {
            return $userName;
        }

        return trim((string) ($user->email ?: $user->phone ?: ''));
    }
}
