<?php

namespace Tests\Feature\Layout;

use Feeder\Core\Enums\CompanyStatus;
use Feeder\Core\Enums\PortalCode;
use Feeder\Core\Enums\UserStatus;
use Feeder\Core\Enums\UserType;
use Feeder\Core\Models\Company;
use Feeder\Core\Models\Permission;
use Feeder\Core\Models\Portal;
use Feeder\Core\Models\Role;
use Feeder\Core\Models\User;
use Feeder\Core\Models\UserProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Support\SetsUpMarketData;
use Tests\Support\UsesMysqlTestDatabase;
use Tests\TestCase;

class NavbarAndFaviconTest extends TestCase
{
    use SetsUpMarketData;
    use UsesMysqlTestDatabase;

    private Portal $resellerPortal;

    private Role $ownerRole;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpMysqlTestDatabase();
        $this->seedMarketLookups();
        config(['cache.default' => 'array']);

        $this->resellerPortal = Portal::query()->firstOrCreate(
            ['code' => PortalCode::RESELLER->value],
            [
                'uuid' => (string) Str::uuid(),
                'name' => 'Reseller Portal',
                'is_active' => true,
            ]
        );

        $this->ownerRole = Role::query()->firstOrCreate(
            ['portal_id' => $this->resellerPortal->id, 'slug' => 'owner'],
            [
                'uuid' => (string) Str::uuid(),
                'name' => 'Owner',
                'is_system' => true,
            ]
        );
    }

    protected function tearDown(): void
    {
        $this->tearDownMysqlTestDatabase();

        parent::tearDown();
    }

    public function test_reseller_login_uses_the_reseller_favicon(): void
    {
        $this->assertFileExists(public_path('assets/images/fav-reseller.png'));

        $this->get(route('login'))
            ->assertOk()
            ->assertSee(asset('assets/images/fav-reseller.png'), false)
            ->assertDontSee(asset('assets/images/fav-admin.png'), false)
            ->assertDontSee(asset('assets/images/fav-supplier.png'), false)
            ->assertDontSee('assets/images/favicon-32x32.png', false)
            ->assertDontSee('assets/images/favicon.png', false);
    }

    public function test_reseller_navbar_shows_own_company_and_reseller_name_with_logout_only(): void
    {
        $owner = $this->makeOwner('Own Reseller Co', 'OWNRLOGO12', 'Reseller', 'Owner');
        $this->makeOwner('Other Reseller Co', 'OTHRLOGO99', 'Other', 'Reseller');

        $response = $this->actingAs($owner)->get(route('dashboard'));
        $response->assertOk();

        $html = $response->getContent();
        $header = $this->headerMarkup($html);
        $profile = $this->profileMarkup($html);

        $this->assertStringNotContainsString('messages-item', $header);
        $this->assertStringNotContainsString('calendar-item', $header);
        $this->assertStringNotContainsString('language-item', $header);
        $this->assertStringNotContainsString('calendar_today', $header);
        $this->assertStringContainsString('Own Reseller Co', $profile);
        $this->assertStringContainsString('Reseller Owner', $profile);
        $this->assertStringContainsString(
            route('files.thumbnail', ['uuid' => 'OWNRLOGO12', 'size' => 'md']),
            $profile,
        );
        $this->assertStringNotContainsString('Other Reseller Co', $profile);
        $this->assertStringNotContainsString('OTHRLOGO99', $profile);
        $this->assertStringNotContainsString('Mateo Luca', $html);
        $this->assertStringNotContainsString('My Profile', $profile);
        $this->assertStringNotContainsString('Settings', $profile);
        $this->assertStringNotContainsString('Support', $profile);
        $this->assertStringContainsString('Logout', $profile);
        $this->assertStringContainsString('id="logout-form"', $html);
        $this->assertMatchesRegularExpression(
            '/<form[^>]*id="logout-form"[^>]*method="POST"[^>]*action="'.preg_quote(route('logout'), '/').'"/i',
            $html,
        );

        $this->actingAs($owner)
            ->post(route('logout'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_reseller_navbar_falls_back_when_company_logo_is_missing(): void
    {
        $owner = $this->makeOwner('Fallback Reseller Co', null, 'Fallback', 'Reseller');

        $response = $this->actingAs($owner)->get(route('dashboard'));
        $response->assertOk();

        $profile = $this->profileMarkup($response->getContent());

        $this->assertStringContainsString('Fallback Reseller Co', $profile);
        $this->assertStringContainsString('Fallback Reseller', $profile);
        $this->assertStringContainsString(asset('assets/images/profile.jpg'), $profile);
        $this->assertStringContainsString('Logout', $profile);
    }

    private function makeOwner(string $companyName, ?string $logoUuid, string $firstName, string $lastName): User
    {
        $company = Company::query()->create([
            'uuid' => (string) Str::uuid(),
            'portal_id' => $this->resellerPortal->id,
            'name' => $companyName,
            'email' => 'reseller-'.Str::uuid().'@feeder.local',
            'phone' => '077'.random_int(100000, 999999),
            'registration_number' => 'REG-'.Str::random(6),
            'status' => CompanyStatus::ACTIVE->value,
            'logo_uuid' => $logoUuid,
        ]);

        $user = User::query()->create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'role_id' => $this->ownerRole->id,
            'user_type' => UserType::OWNER->value,
            'email' => 'owner-'.Str::uuid().'@feeder.local',
            'phone' => '071'.random_int(1000000, 9999999),
            'password' => Hash::make('password'),
            'status' => UserStatus::ACTIVE->value,
            'phone_verified_at' => now(),
        ]);

        UserProfile::query()->create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'first_name' => $firstName,
            'last_name' => $lastName,
        ]);

        $company->forceFill(['owner_user_id' => $user->id])->save();
        $this->configureResellerCompany($company, ['lk']);
        $this->grantDirectPermissions($user, ['dashboard.view', 'orders.view']);

        return $user->fresh(['company', 'profile', 'role']);
    }

    /**
     * @param  list<string>  $slugs
     */
    private function grantDirectPermissions(User $user, array $slugs): void
    {
        foreach ($slugs as $slug) {
            $permission = Permission::query()->firstOrCreate(
                ['portal_id' => $this->resellerPortal->id, 'slug' => $slug],
                [
                    'uuid' => (string) Str::uuid(),
                    'module' => 'Reseller',
                    'group' => 'General',
                    'name' => $slug,
                    'sort_order' => 1,
                ]
            );

            DB::table('user_permissions')->updateOrInsert(
                ['user_id' => $user->id, 'permission_id' => $permission->id],
                ['allowed' => true, 'created_at' => now(), 'updated_at' => now()]
            );
        }
    }

    private function headerMarkup(string $html): string
    {
        $start = strpos($html, 'id="header-area"');
        $end = strpos($html, '</header>');

        $this->assertNotFalse($start, 'The portal header was not found.');
        $this->assertNotFalse($end, 'The portal header close tag was not found.');

        return substr($html, $start, $end - $start);
    }

    private function profileMarkup(string $html): string
    {
        $header = $this->headerMarkup($html);
        $start = strpos($header, 'dropdown admin-profile');

        $this->assertNotFalse($start, 'The navbar profile area was not found.');

        return substr($header, $start);
    }
}
