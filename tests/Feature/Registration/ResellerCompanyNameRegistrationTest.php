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

class ResellerCompanyNameRegistrationTest extends TestCase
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

    public function test_registration_page_keeps_company_name_spaces_while_typing(): void
    {
        $response = $this->get('/auth/register?ref='.urlencode($this->invitationRef));

        $response->assertOk();
        $this->assertCompanyNameInputAllowsSpaces((string) $response->getContent());
    }

    public function test_registration_page_includes_password_confirmation_feedback(): void
    {
        $response = $this->get('/auth/register?ref='.urlencode($this->invitationRef));

        $response->assertOk();
        $response->assertSee('data-password-match-feedback="verifyPasswordMatchFeedback"', false);
        $response->assertSee('data-password-match-password="verifyPasswordMatchFeedback"', false);
        $response->assertSee('data-password-match-confirmation="verifyPasswordMatchFeedback"', false);
        $response->assertSee('assets/js/password-confirmation-feedback.js', false);
        $this->assertPasswordConfirmationFeedbackScript();
    }

    #[DataProvider('validCompanyNames')]
    public function test_company_details_save_accepts_valid_company_names(string $submittedName, string $storedName): void
    {
        $user = $this->createRegisteringReseller();

        $response = $this->withHeader('Accept', 'application/json')->post('/auth/register/company', [
            'user_uuid' => $user->uuid,
            'name' => $submittedName,
            'address' => 'Colombo',
            'customer_care_phone' => '0112345678',
            'logo_uuid' => 'LOGO123456',
            'ref' => $this->invitationRef,
        ]);

        $response->assertOk();
        $response->assertJsonPath('company.name', $storedName);

        $this->assertDatabaseHas('companies', [
            'id' => $user->fresh()->company_id,
            'name' => $storedName,
        ]);
    }

    public function test_company_name_is_required(): void
    {
        $user = $this->createRegisteringReseller();

        $response = $this->withHeader('Accept', 'application/json')->post('/auth/register/company', [
            'user_uuid' => $user->uuid,
            'name' => '   ',
            'address' => 'Colombo',
            'customer_care_phone' => '0112345678',
            'logo_uuid' => 'LOGO123456',
            'ref' => $this->invitationRef,
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['name']);
    }

    public function test_company_name_rejects_values_longer_than_200_characters(): void
    {
        $user = $this->createRegisteringReseller();

        $response = $this->withHeader('Accept', 'application/json')->post('/auth/register/company', [
            'user_uuid' => $user->uuid,
            'name' => str_repeat('A', 201),
            'address' => 'Colombo',
            'customer_care_phone' => '0112345678',
            'logo_uuid' => 'LOGO123456',
            'ref' => $this->invitationRef,
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['name']);
    }

    public function test_company_name_is_rejected_when_missing(): void
    {
        $user = $this->createRegisteringReseller();

        $response = $this->withHeader('Accept', 'application/json')->post('/auth/register/company', [
            'user_uuid' => $user->uuid,
            'address' => 'Colombo',
            'customer_care_phone' => '0112345678',
            'logo_uuid' => 'LOGO123456',
            'ref' => $this->invitationRef,
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['name']);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function validCompanyNames(): array
    {
        return [
            'multi word trading company' => ['ABC Trading Company', 'ABC Trading Company'],
            'multi word fashion house' => ['Lanka Fashion House', 'Lanka Fashion House'],
            'parentheses and punctuation' => ['Best Choice Enterprises (Pvt) Ltd', 'Best Choice Enterprises (Pvt) Ltd'],
            'single word' => ['Feedora', 'Feedora'],
            'leading and trailing whitespace' => ['  ABC Trading Company  ', 'ABC Trading Company'],
        ];
    }

    private function assertCompanyNameInputAllowsSpaces(string $html): void
    {
        $this->assertStringContainsString('id="companyName"', $html);
        $this->assertStringContainsString('maxlength="200"', $html);
        $this->assertStringContainsString('autocomplete="organization"', $html);
        $this->assertDoesNotMatchRegularExpression(
            '/function validateCompanyNameField\(\) \{\s*const value = companyName\.value\.trim\(\);\s*companyName\.value = value;/',
            $html
        );
        $this->assertMatchesRegularExpression(
            '/function validateCompanyNameField\(\) \{\s*const value = companyName\.value\.trim\(\);\s*if \(value\.length === 0\)/',
            $html
        );
        $this->assertStringContainsString('formData.append(\'name\', companyName.value.trim());', $html);
        $this->assertStringContainsString('companyName.value = companyName.value.trim();', $html);
    }

    private function assertPasswordConfirmationFeedbackScript(): void
    {
        $script = (string) file_get_contents(public_path('assets/js/password-confirmation-feedback.js'));

        $this->assertStringContainsString("var MATCH_MESSAGE = 'Passwords match';", $script);
        $this->assertStringContainsString("var MISMATCH_MESSAGE = 'Passwords do not match';", $script);
        $this->assertStringContainsString('passwordValue.length === 0 || confirmationValue.length === 0', $script);
        $this->assertStringContainsString("passwordInput.addEventListener('input', update);", $script);
        $this->assertStringContainsString("confirmationInput.addEventListener('input', update);", $script);
    }

    private function createRegisteringReseller(): User
    {
        $suffix = strtoupper(substr(UuidService::generate(), 0, 6));

        return User::query()->create([
            'uuid' => UuidService::generate(),
            'email' => 'company-name-'.$suffix.'@feeder.local',
            'phone' => '078'.random_int(1000000, 9999999),
            'password' => Hash::make('Password123!'),
            'user_type' => UserType::OWNER->value,
            'status' => UserStatus::REGISTERING->value,
            'phone_verified_at' => now(),
        ]);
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
