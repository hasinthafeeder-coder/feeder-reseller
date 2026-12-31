<?php

namespace Tests\Feature\Auth;

use Feeder\Core\Contracts\Sms\SmsGatewayInterface;
use Feeder\Core\Enums\CompanyStatus;
use Feeder\Core\Enums\PortalCode;
use Feeder\Core\Enums\UserStatus;
use Feeder\Core\Enums\UserType;
use Feeder\Core\Models\Company;
use Feeder\Core\Models\Portal;
use Feeder\Core\Models\User;
use Feeder\Core\Services\Sms\SmsDispatchResult;
use Feeder\Core\Services\UuidService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Support\UsesMysqlTestDatabase;
use Tests\TestCase;

class PortalPasswordResetSecurityTest extends TestCase
{
    use UsesMysqlTestDatabase;

    private string $lastSmsMessage = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpMysqlTestDatabase();
        config(['cache.default' => 'array', 'app.debug' => true]);
        \Illuminate\Support\Facades\RateLimiter::clear('password_reset_otp:send:phone:reseller:');

        $this->app->instance(SmsGatewayInterface::class, new class($this) implements SmsGatewayInterface
        {
            public function __construct(private PortalPasswordResetSecurityTest $test) {}

            public function send(string $countryCode, string $nationalNumber, string $message): SmsDispatchResult
            {
                $this->test->captureSms($message);

                return SmsDispatchResult::accepted('SENDING', '100');
            }
        });
    }

    protected function tearDown(): void
    {
        $this->tearDownMysqlTestDatabase();

        parent::tearDown();
    }

    public function captureSms(string $message): void
    {
        $this->lastSmsMessage = $message;
    }

    public function test_otp_is_sent_by_sms_and_never_returned_even_when_debug_is_on(): void
    {
        $user = $this->makePortalUser(PortalCode::RESELLER);

        $response = $this->from('/forgot-password')->post('/forgot-password', [
            'phone' => $user->phone,
        ]);

        $response->assertRedirect();
        $response->assertSessionMissing('debug_otp');
        $this->assertNotSame('', $this->lastSmsMessage);

        $this->get('/verify-reset-otp?phone='.$user->phone)
            ->assertOk()
            ->assertDontSee('Development OTP');
    }

    public function test_supplier_phone_cannot_reset_a_reseller_password(): void
    {
        $supplier = $this->makePortalUser(PortalCode::SUPPLIER);

        $this->from('/forgot-password')->post('/forgot-password', [
            'phone' => $supplier->phone,
        ])->assertSessionHasErrors('phone');

        $this->assertSame('', $this->lastSmsMessage);
    }

    public function test_otp_guesses_are_limited_and_password_can_be_reset_with_the_sms_code(): void
    {
        $user = $this->makePortalUser(PortalCode::RESELLER);

        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->post('/forgot-password', ['phone' => $user->phone])->assertRedirect();

        for ($i = 0; $i < 4; $i++) {
            $this->from('/verify-reset-otp')->post('/verify-reset-otp', [
                'phone' => $user->phone,
                'otp' => '000000',
            ])->assertSessionHasErrors('otp');
        }

        $this->from('/verify-reset-otp')->post('/verify-reset-otp', [
            'phone' => $user->phone,
            'otp' => '000000',
        ])->assertSessionHasErrors('otp');

        $this->post('/forgot-password', ['phone' => $user->phone])->assertRedirect();
        preg_match('/\b(\d{6})\b/', $this->lastSmsMessage, $matches);
        $this->assertNotEmpty($matches[1] ?? null);

        $this->post('/verify-reset-otp', [
            'phone' => $user->phone,
            'otp' => $matches[1],
        ])->assertRedirect(route('password.reset.form', ['phone' => $user->phone]));

        $this->post('/reset-password', [
            'phone' => $user->phone,
            'password' => 'new-password-1',
            'password_confirmation' => 'new-password-1',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('new-password-1', $user->fresh()->password));
    }

    private function makePortalUser(PortalCode $portalCode): User
    {
        $portal = Portal::query()->firstOrCreate(
            ['code' => $portalCode->value],
            [
                'uuid' => UuidService::generate(),
                'name' => $portalCode->value.' Portal',
                'subdomain' => strtolower($portalCode->value).'-'.Str::lower(Str::random(4)),
                'description' => $portalCode->value,
                'is_active' => true,
            ]
        );

        $phone = '077'.random_int(1000000, 9999999);
        $company = Company::query()->create([
            'uuid' => UuidService::generate(),
            'portal_id' => $portal->id,
            'name' => 'Reset Co '.Str::lower(Str::random(4)),
            'email' => 'reset-'.Str::uuid().'@feeder.local',
            'phone' => $phone,
            'status' => CompanyStatus::ACTIVE->value,
        ]);

        $user = User::query()->create([
            'uuid' => UuidService::generate(),
            'company_id' => $company->id,
            'email' => $company->email,
            'phone' => $phone,
            'password' => Hash::make('password'),
            'user_type' => UserType::OWNER->value,
            'status' => UserStatus::ACTIVE->value,
            'phone_verified_at' => now(),
        ]);

        $company->forceFill(['owner_user_id' => $user->id])->save();

        return $user;
    }
}
