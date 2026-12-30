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

class DashboardLogoLinkTest extends TestCase
{
    use SetsUpMarketData;
    use UsesMysqlTestDatabase;

    private Portal $resellerPortal;

    private Role $ownerRole;

    private Role $ccaRole;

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

        $this->ccaRole = Role::query()->firstOrCreate(
            ['portal_id' => $this->resellerPortal->id, 'slug' => 'call-center-agent'],
            [
                'uuid' => (string) Str::uuid(),
                'name' => 'Call Center Agent',
                'is_system' => true,
            ]
        );
    }

    protected function tearDown(): void
    {
        $this->tearDownMysqlTestDatabase();

        parent::tearDown();
    }

    public function test_owner_logo_opens_the_reseller_dashboard(): void
    {
        $owner = $this->makeOwner(['dashboard.view', 'orders.view']);

        $this->get(route('dashboard'))->assertRedirect(route('login'));

        $response = $this->actingAs($owner)->get(route('dashboard'));
        $response->assertOk();

        $logoHref = $this->logoHref($response->getContent());

        $this->assertSame(route('dashboard'), $logoHref);
        $this->assertStringNotContainsString('index.html', $logoHref);
        $this->assertStringNotContainsString('/call-center/dashboard', $logoHref);

        $this->actingAs($owner)->get($logoHref)->assertOk();
        $this->actingAs($owner)->get(route('cca.dashboard'))->assertForbidden();
    }

    public function test_cca_logo_opens_the_cca_dashboard(): void
    {
        $owner = $this->makeOwner(['dashboard.view', 'orders.view']);
        $cca = $this->makeCca($owner->company_id, '0778'.random_int(100000, 999999), '75.00', ['orders.view']);

        $this->actingAs($cca)
            ->get(route('dashboard'))
            ->assertRedirect(route('cca.dashboard'));

        $response = $this->actingAs($cca)->get(route('cca.dashboard'));
        $response->assertOk();

        $logoHref = $this->logoHref($response->getContent());

        $this->assertSame(route('cca.dashboard'), $logoHref);
        $this->assertStringNotContainsString('index.html', $logoHref);

        $this->actingAs($cca)->get($logoHref)->assertOk();
    }

    private function logoHref(string $html): string
    {
        $matched = preg_match(
            '/<a href="([^"]+)" class="d-block text-decoration-none position-relative">\s*<img[^>]*logo-icon\.png/s',
            $html,
            $matches,
        );

        $this->assertSame(1, $matched, 'The portal layout logo link was not found.');

        return html_entity_decode($matches[1], ENT_QUOTES);
    }

    /**
     * @param  list<string>  $permissionSlugs
     */
    private function makeOwner(array $permissionSlugs): User
    {
        $company = Company::query()->create([
            'uuid' => (string) Str::uuid(),
            'portal_id' => $this->resellerPortal->id,
            'name' => 'Reseller Co '.Str::random(5),
            'email' => 'reseller-'.Str::uuid().'@feeder.local',
            'phone' => '077'.random_int(100000, 999999),
            'registration_number' => 'REG-'.Str::random(6),
            'status' => CompanyStatus::ACTIVE->value,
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

        $company->forceFill(['owner_user_id' => $user->id])->save();
        $this->configureResellerCompany($company, ['lk']);
        $this->grantDirectPermissions($user, $permissionSlugs);

        return $user->fresh(['company']);
    }

    /**
     * @param  list<string>  $permissionSlugs
     */
    private function makeCca(int $companyId, string $phone, ?string $commissionRate, array $permissionSlugs): User
    {
        $user = User::query()->create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $companyId,
            'role_id' => $this->ccaRole->id,
            'user_type' => UserType::EMPLOYEE->value,
            'email' => 'cca-'.Str::uuid().'@feeder.local',
            'phone' => $phone,
            'password' => Hash::make('password'),
            'status' => UserStatus::ACTIVE->value,
            'phone_verified_at' => now(),
        ]);

        UserProfile::query()->create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'first_name' => 'Agent',
            'last_name' => substr($phone, -4),
            'agent_commission_per_order' => $commissionRate,
        ]);

        $this->grantDirectPermissions($user, $permissionSlugs);

        return $user->fresh(['profile', 'role.portal', 'company']);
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
