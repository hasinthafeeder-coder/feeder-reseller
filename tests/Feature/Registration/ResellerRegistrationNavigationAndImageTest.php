<?php

namespace Tests\Feature\Registration;

use Feeder\Core\Enums\CompanyStatus;
use Feeder\Core\Enums\PortalCode;
use Feeder\Core\Enums\UserStatus;
use Feeder\Core\Enums\UserType;
use Feeder\Core\Models\Company;
use Feeder\Core\Models\Portal;
use Feeder\Core\Models\User;
use Feeder\Core\Services\FileService;
use Feeder\Core\Services\Referral\ReferralService;
use Feeder\Core\Services\UuidService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Mockery;
use Tests\Support\UsesMysqlTestDatabase;
use Tests\TestCase;

class ResellerRegistrationNavigationAndImageTest extends TestCase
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

    public function test_registration_page_includes_step_navigation_photo_guidelines_and_preserved_fixes(): void
    {
        $response = $this->get('/auth/register?ref='.urlencode($this->invitationRef));

        $response->assertOk();
        $html = (string) $response->getContent();

        $response->assertSee('View guidelines', false);
        $response->assertSee('assets/images/guidelines/personal-photo-guideline.jpg', false);
        $response->assertSee('assets/images/guidelines/company-logo-guideline.jpg', false);
        $response->assertSee('id="personalPhotoGuidelineModal"', false);
        $response->assertSee('id="companyLogoGuidelineModal"', false);
        $response->assertSee('data-bs-target="#personalPhotoGuidelineModal"', false);
        $response->assertSee('data-bs-target="#companyLogoGuidelineModal"', false);
        $response->assertSee('id="personalImageInput"', false);
        $response->assertSee('id="companyLogoInput"', false);
        $response->assertSee('is-upload-locked', false);
        $response->assertSee('shown.bs.modal', false);
        $response->assertSee('.wizard-tabs2 .nav-link.is-locked .step-number', false);
        $response->assertDontSee('Personal Profile Photo Guidelines', false);
        $response->assertSee('Maximum file size 2 MB', false);
        $response->assertSee('data-registration-back="1"', false);
        $response->assertSee('data-registration-back="2"', false);
        $response->assertSee('data-registration-back="3"', false);
        $response->assertSee('data-registration-next="3"', false);
        $response->assertSee('data-registration-next="4"', false);
        $response->assertSee('assets/js/image-upload-validation.js', false);
        $response->assertSee('data-password-match-feedback="verifyPasswordMatchFeedback"', false);
        $response->assertSee('assets/js/password-confirmation-feedback.js', false);

        $this->assertStringContainsString('id="saveStep2Btn"', $html);
        $this->assertStringContainsString('id="saveStep3Btn"', $html);
        $this->assertStringContainsString('type="button" id="activateStep2Btn"', $html);
        $this->assertStringContainsString('type="button" id="saveStep2Btn"', $html);
        $this->assertStringContainsString('type="button" id="saveStep3Btn"', $html);
        $this->assertStringContainsString('goToRegistrationStep(3);', $html);
        $this->assertStringContainsString('goToRegistrationStep(4);', $html);
        $this->assertStringContainsString('await savePersonalDetails();', $html);
        $this->assertStringContainsString('await saveCompanyDetails();', $html);
        $this->assertMatchesRegularExpression('/id="personalImageInput"[^>]*disabled/', $html);
        $this->assertMatchesRegularExpression('/id="companyLogoInput"[^>]*disabled/', $html);
        $this->assertDoesNotMatchRegularExpression(
            '/id="activateStep2Btn"[^>]*data-bs-toggle="tab"/',
            $html
        );
        $this->assertDoesNotMatchRegularExpression(
            '/function validateAddressField\(\) \{\s*const value = address\.value\.trim\(\);\s*address\.value = value;/',
            $html
        );
    }

    public function test_personal_photo_rejects_files_larger_than_two_megabytes(): void
    {
        $user = $this->createRegisteringReseller();

        $response = $this->withHeader('Accept', 'application/json')->post('/auth/register/personal', [
            'user_uuid' => $user->uuid,
            'first_name' => 'Kamal',
            'last_name' => 'Silva',
            'nic' => $this->uniqueNic(),
            'address' => 'No 25, Main Street',
            'profile_photo' => UploadedFile::fake()->image('profile.jpg', 512, 512)->size(2049),
            'ref' => $this->invitationRef,
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['profile_photo']);
        $response->assertJsonPath('errors.profile_photo.0', 'Maximum profile photo size is 2 MB.');
    }

    public function test_personal_photo_rejects_non_square_images(): void
    {
        $user = $this->createRegisteringReseller();

        $response = $this->withHeader('Accept', 'application/json')->post('/auth/register/personal', [
            'user_uuid' => $user->uuid,
            'first_name' => 'Kamal',
            'last_name' => 'Silva',
            'nic' => $this->uniqueNic(),
            'address' => 'No 25, Main Street',
            'profile_photo' => UploadedFile::fake()->image('profile.jpg', 640, 320),
            'ref' => $this->invitationRef,
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['profile_photo']);
        $response->assertJsonPath('errors.profile_photo.0', 'Profile photo must use a 1:1 square aspect ratio.');
    }

    public function test_personal_photo_accepts_square_image_within_size_limit(): void
    {
        $user = $this->createRegisteringReseller();

        $fileService = Mockery::mock(FileService::class);
        $fileService->shouldReceive('upload')
            ->once()
            ->andReturn([
                'file' => [
                    'uuid' => 'PHOTO12345',
                ],
            ]);
        $this->app->instance(FileService::class, $fileService);

        $response = $this->withHeader('Accept', 'application/json')->post('/auth/register/personal', [
            'user_uuid' => $user->uuid,
            'first_name' => 'Kamal',
            'last_name' => 'Silva',
            'nic' => $this->uniqueNic(),
            'address' => 'No 25, Main Street',
            'profile_photo' => UploadedFile::fake()->image('profile.jpg', 512, 512),
            'ref' => $this->invitationRef,
        ]);

        $response->assertOk();
        $response->assertJsonPath('profile.profile_photo', 'PHOTO12345');
    }

    public function test_company_logo_rejects_non_square_and_oversized_images(): void
    {
        $user = $this->createRegisteringReseller();

        $nonSquare = $this->withHeader('Accept', 'application/json')->post('/auth/register/company', [
            'user_uuid' => $user->uuid,
            'name' => 'ABC Trading Company',
            'address' => 'Colombo',
            'customer_care_phone' => '0112345678',
            'logo' => UploadedFile::fake()->image('logo.jpg', 400, 200),
            'ref' => $this->invitationRef,
        ]);

        $nonSquare->assertUnprocessable();
        $nonSquare->assertJsonValidationErrors(['logo']);
        $nonSquare->assertJsonPath('errors.logo.0', 'Company logo must use a 1:1 square aspect ratio.');

        $oversized = $this->withHeader('Accept', 'application/json')->post('/auth/register/company', [
            'user_uuid' => $user->uuid,
            'name' => 'ABC Trading Company',
            'address' => 'Colombo',
            'customer_care_phone' => '0112345678',
            'logo' => UploadedFile::fake()->image('logo.jpg', 512, 512)->size(2049),
            'ref' => $this->invitationRef,
        ]);

        $oversized->assertUnprocessable();
        $oversized->assertJsonValidationErrors(['logo']);
        $oversized->assertJsonPath('errors.logo.0', 'Maximum company logo size is 2 MB.');
    }

    private function createRegisteringReseller(): User
    {
        $suffix = strtoupper(substr(UuidService::generate(), 0, 6));

        return User::query()->create([
            'uuid' => UuidService::generate(),
            'email' => 'image-reg-'.$suffix.'@feeder.local',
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
