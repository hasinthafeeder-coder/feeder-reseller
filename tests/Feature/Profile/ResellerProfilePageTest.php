<?php

namespace Tests\Feature\Profile;

use Feeder\Core\Enums\CompanyStatus;
use Feeder\Core\Enums\PortalCode;
use Feeder\Core\Enums\UserStatus;
use Feeder\Core\Enums\UserType;
use Feeder\Core\Models\Company;
use Feeder\Core\Models\Permission;
use Feeder\Core\Models\Portal;
use Feeder\Core\Models\Role;
use Feeder\Core\Models\ReferralCode;
use Feeder\Core\Models\User;
use Feeder\Core\Models\UserProfile;
use Feeder\Core\Services\Referral\ReferralService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Support\UsesMysqlTestDatabase;
use Tests\TestCase;

class ResellerProfilePageTest extends TestCase
{
    use UsesMysqlTestDatabase;

    private Portal $resellerPortal;

    private Role $ownerRole;

    private Role $agentRole;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpMysqlTestDatabase();
        config(['cache.default' => 'array']);

        $this->resellerPortal = Portal::query()->firstOrCreate(
            ['code' => PortalCode::RESELLER->value],
            [
                'uuid' => (string) Str::uuid(),
                'name' => 'Reseller Portal',
                'subdomain' => 'reseller',
                'description' => 'Reseller Portal',
                'is_active' => true,
            ]
        );

        $this->ownerRole = $this->resellerRole('owner');
        $this->agentRole = $this->resellerRole('call-center-agent');
    }

    protected function tearDown(): void
    {
        $this->tearDownMysqlTestDatabase();

        parent::tearDown();
    }

    public function test_authenticated_reseller_can_open_portal_my_profile_page(): void
    {
        $owner = $this->createOwner('Alpha Profile Co', 'Hasintha', 'Perera');
        $this->grantDirectPermissions($owner, ['dashboard.view']);

        $response = $this->actingAs($owner->fresh(['company', 'profile', 'role.portal']))
            ->get(route('profile.edit'));

        $response->assertOk();
        $response->assertSee('My Profile');
        $response->assertSee('Hasintha Perera');
        $response->assertSee('Alpha Profile Co');
        $response->assertSee($owner->email);
        $response->assertSee('Orders Overview');
        $response->assertSee('Call Center Overview');
        $response->assertSee('Team & Sales', false);
        $response->assertSee('Financial Overview');
        $response->assertDontSee('Update your account\'s profile information and email address.');
        $response->assertDontSee('Delete Account');
        $response->assertDontSee('Once your account is deleted');
        $response->assertDontSee('send-verification');
    }

    public function test_my_profile_referral_link_uses_canonical_reseller_registration_url(): void
    {
        $owner = $this->createOwner('Referral Profile Co', 'Referral', 'Owner');
        $this->grantDirectPermissions($owner, ['dashboard.view']);
        $code = app(ReferralService::class)->ensureUserHasReferralCode($owner);

        $expected = 'https://reseller.feederglobal.tech/auth/register?ref='.urlencode((string) $code->code);

        $response = $this->actingAs($owner->fresh(['company', 'profile', 'role.portal', 'referralCode']))
            ->get(route('profile.edit'));

        $response->assertOk();
        $response->assertSee($expected, false);
        $this->assertSame($expected, app(ReferralService::class)->registrationUrl((string) $code->code));
        $this->assertNotNull(ReferralCode::query()->where('user_id', $owner->id)->first());
    }

    public function test_my_profile_does_not_show_another_company(): void
    {
        $owner = $this->createOwner('Visible Reseller Co', 'Visible', 'Owner');
        $this->createOwner('Hidden Reseller Co', 'Hidden', 'Owner');
        $this->grantDirectPermissions($owner, ['dashboard.view']);

        $response = $this->actingAs($owner->fresh(['company', 'profile', 'role.portal']))
            ->get(route('profile.edit'));

        $response->assertOk();
        $response->assertSee('Visible Reseller Co');
        $response->assertDontSee('Hidden Reseller Co');
    }

    public function test_call_center_agent_sees_own_profile_statistics(): void
    {
        $owner = $this->createOwner('Agent Parent Co', 'Parent', 'Owner');
        $agent = $this->createAgent($owner->company_id, 'Sachini', 'Agent');

        $response = $this->actingAs($agent->fresh(['company', 'profile', 'role.portal']))
            ->get(route('profile.edit'));

        $response->assertOk();
        $response->assertSee('Sachini Agent');
        $response->assertSee('Agent Parent Co');
        $response->assertSee('Call Center Statistics');
        $response->assertDontSee('Team & Sales', false);
        $response->assertDontSee('Financial Overview');
        $response->assertDontSee('Delete Account');
    }

    public function test_guest_is_redirected_from_my_profile_page_to_login(): void
    {
        $this->get(route('profile.edit'))
            ->assertRedirect(route('login'));
    }

    private function createOwner(string $companyName, string $firstName, string $lastName): User
    {
        $suffix = Str::lower(Str::random(6));
        $phone = '070'.random_int(1000000, 9999999);

        $company = Company::query()->create([
            'uuid' => (string) Str::uuid(),
            'portal_id' => $this->resellerPortal->id,
            'name' => $companyName,
            'email' => 'company-'.$suffix.'@feeder.local',
            'phone' => $phone,
            'registration_number' => 'REG-'.$suffix,
            'status' => CompanyStatus::ACTIVE->value,
        ]);

        $owner = User::query()->create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'role_id' => $this->ownerRole->id,
            'email' => 'owner-'.$suffix.'@feeder.local',
            'phone' => $phone,
            'password' => Hash::make('password'),
            'user_type' => UserType::OWNER->value,
            'status' => UserStatus::ACTIVE->value,
            'phone_verified_at' => now(),
            'is_master_reseller' => false,
        ]);

        UserProfile::query()->create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $owner->id,
            'first_name' => $firstName,
            'last_name' => $lastName,
        ]);

        $company->forceFill(['owner_user_id' => $owner->id])->save();

        return $owner->fresh(['company', 'profile', 'role.portal']);
    }

    private function createAgent(int|string $companyId, string $firstName, string $lastName): User
    {
        $phone = '077'.random_int(1000000, 9999999);

        $agent = User::query()->create([
            'uuid' => (string) Str::uuid(),
            'company_id' => (int) $companyId,
            'role_id' => $this->agentRole->id,
            'email' => $phone.'@reseller.local',
            'phone' => $phone,
            'password' => Hash::make('password'),
            'user_type' => UserType::EMPLOYEE->value,
            'status' => UserStatus::ACTIVE->value,
            'phone_verified_at' => now(),
            'is_master_reseller' => false,
        ]);

        UserProfile::query()->create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $agent->id,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'agent_commission_per_order' => '10.00',
        ]);

        return $agent->fresh(['company', 'profile', 'role.portal']);
    }

    private function resellerRole(string $slug): Role
    {
        $role = Role::query()
            ->where('slug', $slug)
            ->whereNull('deleted_at')
            ->whereHas('portal', fn ($query) => $query->where('code', PortalCode::RESELLER->value))
            ->first();

        $this->assertNotNull($role, "Missing RESELLER role: {$slug}");

        return $role;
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
}
