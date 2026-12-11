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
use Tests\Support\UsesMysqlTestDatabase;
use Tests\TestCase;

class ResellerRegistrationRegressionTest extends TestCase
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

    public function test_direct_registration_page_without_invitation_is_blocked(): void
    {
        $response = $this->get('/auth/register');

        $response->assertRedirect(route('login'));
    }

    public function test_valid_invitation_link_opens_registration_page(): void
    {
        $response = $this->get('/auth/register?ref='.urlencode($this->invitationRef));

        $response->assertOk();
        $response->assertSee('Contact Number', false);
    }

    public function test_existing_reseller_registration_still_works(): void
    {
        $user = User::query()->create([
            'uuid' => UuidService::generate(),
            'email' => 'reseller@example.com',
            'phone' => '0711111111',
            'password' => Hash::make('Password123!'),
            'user_type' => 'OWNER',
            'status' => UserStatus::REGISTERING->value,
            'phone_verified_at' => now(),
        ]);

        $response = $this->withHeader('Accept', 'application/json')->post('/auth/register/personal', [
            'user_uuid' => $user->uuid,
            'first_name' => 'Kamal',
            'last_name' => 'Silva',
            'nic' => '123456789V',
            'address' => 'Colombo',
            'profile_photo_uuid' => 'PHOTO12345',
            'ref' => $this->invitationRef,
        ]);

        $response->assertOk();
        $response->assertJsonPath('profile.nic', '123456789V');
    }

    public function test_reseller_registration_does_not_assign_home_country(): void
    {
        $user = User::query()->create([
            'uuid' => UuidService::generate(),
            'email' => 'reseller-home@example.com',
            'phone' => '0722222222',
            'password' => Hash::make('Password123!'),
            'user_type' => 'OWNER',
            'status' => UserStatus::REGISTERING->value,
            'phone_verified_at' => now(),
        ]);

        $user->load('company');

        $this->assertNull($user->company?->home_country_id);
    }

    public function test_reseller_registration_rejects_invalid_sri_lankan_nic(): void
    {
        $user = User::query()->create([
            'uuid' => UuidService::generate(),
            'email' => 'reseller2@example.com',
            'phone' => '0733333333',
            'password' => Hash::make('Password123!'),
            'user_type' => 'OWNER',
            'status' => UserStatus::REGISTERING->value,
            'phone_verified_at' => now(),
        ]);

        $response = $this->withHeader('Accept', 'application/json')->post('/auth/register/personal', [
            'user_uuid' => $user->uuid,
            'first_name' => 'Kamal',
            'last_name' => 'Silva',
            'nic' => 'INVALID',
            'address' => 'Colombo',
            'profile_photo_uuid' => 'PHOTO12345',
            'ref' => $this->invitationRef,
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['nic']);
    }

    public function test_reseller_phone_validation_still_accepts_sri_lankan_numbers(): void
    {
        \Illuminate\Support\Facades\Http::fake([
            'apiv2.ipromo.lk/*' => \Illuminate\Support\Facades\Http::response([
                'status' => 'SENDING',
                'status_code' => 100,
            ], 200),
        ]);

        config([
            'feeder.sms.ipromo.username' => 'test-user',
            'feeder.sms.ipromo.api_key' => 'test-key',
        ]);

        $response = $this->withHeader('Accept', 'application/json')->post('/auth/register/send-otp', [
            'phone' => '0744444444',
            'ref' => $this->invitationRef,
        ]);

        $response->assertOk();
        $response->assertJsonMissing(['otp']);
        $response->assertJsonStructure(['message', 'expires_in', 'resend_available_in']);
    }

    public function test_otp_send_without_invitation_is_rejected(): void
    {
        $response = $this->withHeader('Accept', 'application/json')->post('/auth/register/send-otp', [
            'phone' => '0744444444',
        ]);

        $response->assertForbidden();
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
            'phone' => '0700000099',
            'status' => CompanyStatus::ACTIVE->value,
        ]);

        $user = User::query()->create([
            'uuid' => UuidService::generate(),
            'company_id' => $company->id,
            'email' => 'invite-issuer@example.com',
            'phone' => '0700000099',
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
