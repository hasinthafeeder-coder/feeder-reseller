<?php

namespace Tests\Feature\Registration;

use Feeder\Core\Enums\CompanyStatus;
use Feeder\Core\Enums\PortalCode;
use Feeder\Core\Enums\UserStatus;
use Feeder\Core\Enums\UserType;
use Feeder\Core\Models\Company;
use Feeder\Core\Models\Portal;
use Feeder\Core\Models\User;
use Feeder\Core\Services\Referral\ReferralService;
use Feeder\Core\Services\UuidService;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\UsesMysqlTestDatabase;
use Tests\TestCase;

class ResellerAddressRegistrationTest extends TestCase
{
    use UsesMysqlTestDatabase;

    private string $invitationRef = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpMysqlTestDatabase();
        $this->seedResellerPortal();
        $this->invitationRef = $this->seedActiveInvitationCode();
    }

    protected function tearDown(): void
    {
        $this->tearDownMysqlTestDatabase();

        parent::tearDown();
    }

    public function test_registration_page_keeps_address_spaces_while_typing(): void
    {
        $response = $this->get('/auth/register?ref='.urlencode($this->invitationRef));

        $response->assertOk();
        $this->assertAddressInputsAllowSpaces((string) $response->getContent());
    }

    #[DataProvider('validAddresses')]
    public function test_personal_details_save_accepts_valid_addresses(string $submittedAddress, string $storedAddress): void
    {
        $user = $this->createRegisteringReseller();

        $response = $this->withHeader('Accept', 'application/json')->post('/auth/register/personal', [
            'user_uuid' => $user->uuid,
            'first_name' => 'Kamal',
            'last_name' => 'Silva',
            'nic' => $this->uniqueNic(),
            'address' => $submittedAddress,
            'profile_photo_uuid' => 'PHOTO12345',
            'ref' => $this->invitationRef,
        ]);

        $response->assertOk();
        $response->assertJsonPath('profile.address', $storedAddress);

        $this->assertDatabaseHas('user_profiles', [
            'user_id' => $user->id,
            'address' => $storedAddress,
        ]);
    }

    #[DataProvider('validAddresses')]
    public function test_company_details_save_accepts_valid_addresses(string $submittedAddress, string $storedAddress): void
    {
        $user = $this->createRegisteringReseller();

        $response = $this->withHeader('Accept', 'application/json')->post('/auth/register/company', [
            'user_uuid' => $user->uuid,
            'name' => 'ABC Trading Company',
            'address' => $submittedAddress,
            'customer_care_phone' => '0112345678',
            'logo_uuid' => 'LOGO123456',
            'ref' => $this->invitationRef,
        ]);

        $response->assertOk();
        $response->assertJsonPath('company.address', $storedAddress);

        $this->assertDatabaseHas('company_addresses', [
            'company_id' => $user->fresh()->company_id,
            'address' => $storedAddress,
        ]);
    }

    public function test_residential_address_is_required(): void
    {
        $user = $this->createRegisteringReseller();

        $response = $this->withHeader('Accept', 'application/json')->post('/auth/register/personal', [
            'user_uuid' => $user->uuid,
            'first_name' => 'Kamal',
            'last_name' => 'Silva',
            'nic' => $this->uniqueNic(),
            'address' => '   ',
            'profile_photo_uuid' => 'PHOTO12345',
            'ref' => $this->invitationRef,
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['address']);
    }

    public function test_company_address_is_required(): void
    {
        $user = $this->createRegisteringReseller();

        $response = $this->withHeader('Accept', 'application/json')->post('/auth/register/company', [
            'user_uuid' => $user->uuid,
            'name' => 'ABC Trading Company',
            'address' => '   ',
            'customer_care_phone' => '0112345678',
            'logo_uuid' => 'LOGO123456',
            'ref' => $this->invitationRef,
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['address']);
    }

    public function test_residential_address_rejects_values_longer_than_500_characters(): void
    {
        $user = $this->createRegisteringReseller();

        $response = $this->withHeader('Accept', 'application/json')->post('/auth/register/personal', [
            'user_uuid' => $user->uuid,
            'first_name' => 'Kamal',
            'last_name' => 'Silva',
            'nic' => $this->uniqueNic(),
            'address' => str_repeat('A', 501),
            'profile_photo_uuid' => 'PHOTO12345',
            'ref' => $this->invitationRef,
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['address']);
    }

    public function test_company_address_rejects_values_longer_than_500_characters(): void
    {
        $user = $this->createRegisteringReseller();

        $response = $this->withHeader('Accept', 'application/json')->post('/auth/register/company', [
            'user_uuid' => $user->uuid,
            'name' => 'ABC Trading Company',
            'address' => str_repeat('A', 501),
            'customer_care_phone' => '0112345678',
            'logo_uuid' => 'LOGO123456',
            'ref' => $this->invitationRef,
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['address']);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function validAddresses(): array
    {
        return [
            'house number and street' => ['No 25, Main Street', 'No 25, Main Street'],
            'slash house number' => ['123/A Temple Road', '123/A Temple Road'],
            'city postal and country' => ['Colombo 05, Sri Lanka', 'Colombo 05, Sri Lanka'],
            'single word' => ['Colombo', 'Colombo'],
            'leading and trailing whitespace' => ['  No 25, Main Street  ', 'No 25, Main Street'],
        ];
    }

    private function assertAddressInputsAllowSpaces(string $html): void
    {
        $this->assertStringContainsString('id="address"', $html);
        $this->assertStringContainsString('id="companyAddress"', $html);
        $this->assertStringContainsString('maxlength="500"', $html);
        $this->assertStringContainsString('autocomplete="street-address"', $html);
        $this->assertDoesNotMatchRegularExpression(
            '/function validateAddressField\(\) \{\s*const value = address\.value\.trim\(\);\s*address\.value = value;/',
            $html
        );
        $this->assertDoesNotMatchRegularExpression(
            '/function validateCompanyAddressField\(\) \{\s*const value = companyAddress\.value\.trim\(\);\s*companyAddress\.value = value;/',
            $html
        );
        $this->assertMatchesRegularExpression(
            '/function validateAddressField\(\) \{\s*const value = address\.value\.trim\(\);\s*if \(value\.length === 0\)/',
            $html
        );
        $this->assertMatchesRegularExpression(
            '/function validateCompanyAddressField\(\) \{\s*const value = companyAddress\.value\.trim\(\);\s*if \(value\.length === 0\)/',
            $html
        );
        $this->assertStringContainsString("formData.append('address', address.value.trim());", $html);
        $this->assertStringContainsString("formData.append('address', companyAddress.value.trim());", $html);
        $this->assertStringContainsString('address.value = address.value.trim();', $html);
        $this->assertStringContainsString('companyAddress.value = companyAddress.value.trim();', $html);
    }

    private function createRegisteringReseller(): User
    {
        $suffix = strtoupper(substr(UuidService::generate(), 0, 6));

        return User::query()->create([
            'uuid' => UuidService::generate(),
            'email' => 'address-'.$suffix.'@feeder.local',
            'phone' => '078'.random_int(1000000, 9999999),
            'password' => Hash::make('Password123!'),
            'user_type' => UserType::OWNER->value,
            'status' => UserStatus::REGISTERING->value,
            'phone_verified_at' => now(),
        ]);
    }

    private function uniqueNic(): string
    {
        return random_int(100000000, 999999999).'V';
    }

    private function seedResellerPortal(): void
    {
        Portal::query()->firstOrCreate(
            ['code' => PortalCode::RESELLER->value],
            [
                'uuid' => UuidService::generate(),
                'name' => 'Reseller Portal',
                'is_active' => true,
            ]
        );
    }

    private function seedActiveInvitationCode(): string
    {
        $portal = Portal::query()->where('code', PortalCode::RESELLER->value)->firstOrFail();

        $company = Company::query()->create([
            'uuid' => UuidService::generate(),
            'portal_id' => $portal->id,
            'name' => 'Invite Issuer',
            'phone' => '070'.random_int(1000000, 9999999),
            'status' => CompanyStatus::ACTIVE->value,
        ]);

        $user = User::query()->create([
            'uuid' => UuidService::generate(),
            'company_id' => $company->id,
            'email' => 'invite-issuer-'.$company->uuid.'@example.com',
            'phone' => $company->phone,
            'password' => Hash::make('Password123!'),
            'user_type' => UserType::OWNER->value,
            'status' => UserStatus::ACTIVE->value,
            'phone_verified_at' => now(),
        ]);

        $company->owner_user_id = $user->id;
        $company->save();

        return app(ReferralService::class)->ensureUserHasReferralCode($user)->code;
    }
}
