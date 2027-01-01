<?php

namespace Tests\Feature\Registration;

use Feeder\Core\Enums\CompanyStatus;
use Feeder\Core\Enums\PortalCode;
use Feeder\Core\Enums\UserStatus;
use Feeder\Core\Enums\UserType;
use Feeder\Core\Models\Company;
use Feeder\Core\Models\CompanyAddress;
use Feeder\Core\Models\CompanyBankAccount;
use Feeder\Core\Models\Portal;
use Feeder\Core\Models\ReferralCode;
use Feeder\Core\Models\ReferralRelationship;
use Feeder\Core\Models\User;
use Feeder\Core\Models\UserProfile;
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
        $response->assertSee($this->invitationRef, false);
        $response->assertSee('feeder-theme.css', false);
        $response->assertSee('id="switch-toggle"', false);
        $response->assertSee('[data-theme="dark"] .registration-combobox-list', false);
        $response->assertSee('[data-theme="dark"] .register-card .wizard-tabs2 .nav-item .nav-link', false);
        $response->assertSee('-webkit-autofill', false);
    }

    public function test_reported_referral_code_opens_registration_when_the_code_is_valid(): void
    {
        $code = $this->ensureReportedReferralCodeIsAvailable();

        $response = $this->get('/auth/register?ref='.urlencode($code));

        $response->assertOk();
        $response->assertSee('Contact Number', false);
        $response->assertSee('const referralCode = "'.$code.'"', false);
        $response->assertDontSee('Sign In | Feeder Reseller', false);
    }

    public function test_invalid_referral_code_redirects_to_login_with_the_validation_error(): void
    {
        $response = $this->get('/auth/register?ref=ZZZZZZZZ');

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('error', 'Invalid referral code.');

        $this->followingRedirects()
            ->get('/auth/register?ref=ZZZZZZZZ')
            ->assertOk()
            ->assertSee('Invalid referral code.', false);
    }

    public function test_missing_referral_code_keeps_existing_invitation_requirement(): void
    {
        $response = $this->get('/auth/register');

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('error', 'A valid invitation link is required to register.');
    }

    public function test_registration_post_without_invitation_is_rejected(): void
    {
        $response = $this->withHeader('Accept', 'application/json')->post('/auth/register/user', [
            'phone' => '0755555555',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]);

        $response->assertForbidden();
    }

    public function test_registration_post_requires_csrf_protection(): void
    {
        $route = app('router')->getRoutes()->getByName('reseller.registration.send-otp');

        $this->assertNotNull($route);
        $this->assertContains('web', $route->gatherMiddleware());
        $this->assertTrue(
            collect(app(\Illuminate\Contracts\Http\Kernel::class)->getMiddlewareGroups()['web'] ?? [])
                ->contains(fn ($middleware): bool => is_string($middleware) && str_contains($middleware, 'PreventRequestForgery'))
            || collect(app(\Illuminate\Contracts\Http\Kernel::class)->getMiddlewareGroups()['web'] ?? [])
                ->contains(fn ($middleware): bool => is_string($middleware) && str_contains($middleware, 'ValidateCsrfToken'))
        );
    }

    public function test_successful_registration_submit_records_referral_attribution(): void
    {
        $invitee = $this->makeCompleteRegisteringReseller();

        $response = $this->withHeader('Accept', 'application/json')->post('/auth/register/submit', [
            'user_uuid' => $invitee->uuid,
            'ref' => $this->invitationRef,
        ]);

        $response->assertOk();
        $freshStatus = $invitee->fresh()->status;
        $this->assertSame(
            UserStatus::PENDING->value,
            $freshStatus instanceof UserStatus ? $freshStatus->value : (string) $freshStatus
        );

        $issuer = ReferralCode::query()->where('code', $this->invitationRef)->firstOrFail();
        $relationship = ReferralRelationship::query()
            ->where('child_user_id', $invitee->id)
            ->first();

        $this->assertNotNull($relationship);
        $this->assertSame((int) $issuer->user_id, (int) $relationship->parent_user_id);
        $this->assertSame((int) $issuer->id, (int) $relationship->source_referral_code_id);
    }

    public function test_reseller_dashboard_still_requires_authentication(): void
    {
        $this->get('/main/dashboard')->assertRedirect(route('login'));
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

    private function ensureReportedReferralCodeIsAvailable(): string
    {
        $existing = ReferralCode::query()
            ->whereRaw('UPPER(code) = ?', ['TOCXTL1Z'])
            ->first();

        if ($existing !== null) {
            $this->assertTrue((bool) $existing->is_active);
            app(ReferralService::class)->validateCode('TOCXTL1Z');

            return 'TOCXTL1Z';
        }

        $portal = Portal::query()->where('code', PortalCode::RESELLER->value)->firstOrFail();
        $company = Company::query()->create([
            'uuid' => UuidService::generate(),
            'portal_id' => $portal->id,
            'name' => 'Reported Invite Issuer',
            'phone' => '070'.random_int(1000000, 9999999),
            'status' => CompanyStatus::ACTIVE->value,
        ]);
        $user = User::query()->create([
            'uuid' => UuidService::generate(),
            'company_id' => $company->id,
            'email' => 'reported-invite-'.UuidService::generate().'@feeder.local',
            'phone' => $company->phone,
            'password' => Hash::make('Password123!'),
            'user_type' => UserType::OWNER->value,
            'status' => UserStatus::ACTIVE->value,
            'phone_verified_at' => now(),
        ]);
        $company->owner_user_id = $user->id;
        $company->save();

        ReferralCode::query()->create([
            'uuid' => UuidService::generate(),
            'user_id' => $user->id,
            'code' => 'TOCXTL1Z',
            'is_active' => true,
        ]);

        return 'TOCXTL1Z';
    }

    private function makeCompleteRegisteringReseller(): User
    {
        $portal = Portal::query()->where('code', PortalCode::RESELLER->value)->firstOrFail();
        $suffix = strtoupper(substr(UuidService::generate(), 0, 6));

        $company = Company::query()->create([
            'uuid' => UuidService::generate(),
            'portal_id' => $portal->id,
            'name' => 'Invitee '.$suffix,
            'phone' => '076'.random_int(1000000, 9999999),
            'customer_care_phone' => '0112345678',
            'logo_uuid' => UuidService::generate(),
            'status' => CompanyStatus::ACTIVE->value,
        ]);

        $user = User::query()->create([
            'uuid' => UuidService::generate(),
            'company_id' => $company->id,
            'email' => 'invitee-'.$suffix.'@feeder.local',
            'phone' => $company->phone,
            'password' => Hash::make('Password123!'),
            'user_type' => UserType::OWNER->value,
            'status' => UserStatus::REGISTERING->value,
            'phone_verified_at' => now(),
        ]);

        $company->owner_user_id = $user->id;
        $company->save();

        UserProfile::query()->create([
            'uuid' => UuidService::generate(),
            'user_id' => $user->id,
            'first_name' => 'Nimal',
            'last_name' => 'Perera',
            'nic' => '1990'.random_int(10000000, 99999999),
            'address' => 'Colombo',
            'profile_photo' => UuidService::generate(),
        ]);

        CompanyAddress::query()->create([
            'uuid' => UuidService::generate(),
            'company_id' => $company->id,
            'address' => 'Colombo 03',
        ]);

        CompanyBankAccount::query()->create([
            'uuid' => UuidService::generate(),
            'company_id' => $company->id,
            'account_name' => 'Invitee Account',
            'account_number' => '1234567890',
            'bank_name' => 'Bank of Ceylon',
            'branch_name' => 'Main',
            'bank_code' => '7010',
            'branch_code' => '001',
        ]);

        return $user->fresh();
    }
}
