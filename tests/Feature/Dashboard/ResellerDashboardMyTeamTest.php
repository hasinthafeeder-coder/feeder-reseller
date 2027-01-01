<?php

namespace Tests\Feature\Dashboard;

use App\Services\Dashboard\ResellerDashboardMyTeamService;
use Feeder\Core\Enums\CompanyStatus;
use Feeder\Core\Enums\PortalCode;
use Feeder\Core\Enums\UserStatus;
use Feeder\Core\Enums\UserType;
use Feeder\Core\Models\Company;
use Feeder\Core\Models\Permission;
use Feeder\Core\Models\Portal;
use Feeder\Core\Models\ReferralCode;
use Feeder\Core\Models\ReferralRelationship;
use Feeder\Core\Models\Role;
use Feeder\Core\Models\User;
use Feeder\Core\Services\Referral\ReferralService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Support\SetsUpMarketData;
use Tests\Support\UsesMysqlTestDatabase;
use Tests\TestCase;

class ResellerDashboardMyTeamTest extends TestCase
{
    use SetsUpMarketData;
    use UsesMysqlTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpMysqlTestDatabase();
        $this->seedMarketLookups();
        config(['cache.default' => 'array']);
    }

    protected function tearDown(): void
    {
        $this->tearDownMysqlTestDatabase();

        parent::tearDown();
    }

    public function test_direct_referral_counts_split_active_and_inactive_and_exclude_other_resellers(): void
    {
        $reseller = $this->makeResellerWithPermission(['dashboard.view']);
        $other = $this->makeResellerWithPermission(['dashboard.view']);

        $referralService = app(ReferralService::class);
        $resellerCode = $referralService->ensureUserHasReferralCode($reseller);
        $otherCode = $referralService->ensureUserHasReferralCode($other);

        $activeA = $this->makeResellerUser(UserStatus::ACTIVE);
        $activeB = $this->makeResellerUser(UserStatus::ACTIVE);
        $pending = $this->makeResellerUser(UserStatus::PENDING);
        $suspended = $this->makeResellerUser(UserStatus::SUSPENDED);
        $nested = $this->makeResellerUser(UserStatus::ACTIVE);

        $referralService->createPermanentRelationship($activeA, $resellerCode->code);
        $referralService->createPermanentRelationship($activeB, $resellerCode->code);
        $referralService->createPermanentRelationship($pending, $resellerCode->code);
        $referralService->createPermanentRelationship($suspended, $resellerCode->code);

        // Nested referral under a direct child must not inflate team counts.
        $activeACode = $referralService->ensureUserHasReferralCode($activeA);
        $referralService->createPermanentRelationship($nested, $activeACode->code);

        // Foreign reseller noise must never affect counts or the invite link.
        $foreignActive = $this->makeResellerUser(UserStatus::ACTIVE);
        $foreignPending = $this->makeResellerUser(UserStatus::PENDING);
        $referralService->createPermanentRelationship($foreignActive, $otherCode->code);
        $referralService->createPermanentRelationship($foreignPending, $otherCode->code);

        $summary = app(ResellerDashboardMyTeamService::class)->summaryFor($reseller);

        $this->assertSame(4, $summary['team_members']);
        $this->assertSame(2, $summary['active_members']);
        $this->assertSame(2, $summary['inactive_members']);
        $this->assertSame(
            $summary['team_members'],
            $summary['active_members'] + $summary['inactive_members']
        );
        $this->assertSame(
            'https://reseller.feederglobal.tech/auth/register?ref='.urlencode($resellerCode->code),
            $summary['referral_link']
        );

        $otherSummary = app(ResellerDashboardMyTeamService::class)->summaryFor($other);
        $this->assertSame(2, $otherSummary['team_members']);
        $this->assertSame(1, $otherSummary['active_members']);
        $this->assertSame(1, $otherSummary['inactive_members']);
        $this->assertSame(
            'https://reseller.feederglobal.tech/auth/register?ref='.urlencode($otherCode->code),
            $otherSummary['referral_link']
        );

        $response = $this->actingAs($reseller)->get(route('dashboard'));
        $response->assertOk();

        $section = $this->myTeamSection((string) $response->getContent());
        $this->assertTeamCount($section, 'Team Members', 4);
        $this->assertTeamCount($section, 'Active Members', 2);
        $this->assertTeamCount($section, 'Inactive Members', 2);
        $this->assertStringContainsString(
            htmlspecialchars('https://reseller.feederglobal.tech/auth/register?ref='.urlencode($resellerCode->code), ENT_QUOTES),
            $section
        );
        $this->assertStringContainsString('Copy Link', $section);
        $this->assertStringNotContainsString('FEEDER2026', $section);
        $this->assertStringNotContainsString(
            htmlspecialchars('https://reseller.feederglobal.tech/auth/register?ref='.urlencode($otherCode->code), ENT_QUOTES),
            $section
        );
    }

    public function test_empty_team_and_missing_referral_code_are_handled_gracefully(): void
    {
        $reseller = $this->makeResellerWithPermission(['dashboard.view']);

        $this->assertNull($reseller->referralCode);
        $this->assertSame(0, ReferralRelationship::query()->where('parent_user_id', $reseller->id)->count());

        $summary = app(ResellerDashboardMyTeamService::class)->summaryFor($reseller);

        $this->assertSame([
            'team_members' => 0,
            'active_members' => 0,
            'inactive_members' => 0,
            'referral_link' => null,
        ], $summary);

        // Must not invent a referral code merely to render the dashboard card.
        $this->assertNull($reseller->fresh()->referralCode);
        $this->assertSame(0, ReferralCode::query()->where('user_id', $reseller->id)->count());

        $response = $this->actingAs($reseller)->get(route('dashboard'));
        $response->assertOk();

        $section = $this->myTeamSection((string) $response->getContent());
        $this->assertTeamCount($section, 'Team Members', 0);
        $this->assertTeamCount($section, 'Active Members', 0);
        $this->assertTeamCount($section, 'Inactive Members', 0);
        $this->assertStringContainsString('Referral link unavailable', $section);
        $this->assertStringContainsString('disabled', $section);
    }

    public function test_referral_link_reuses_existing_code_without_creating_another(): void
    {
        $reseller = $this->makeResellerWithPermission(['dashboard.view']);
        $existing = app(ReferralService::class)->ensureUserHasReferralCode($reseller);

        $beforeCount = ReferralCode::query()->where('user_id', $reseller->id)->count();
        $summary = app(ResellerDashboardMyTeamService::class)->summaryFor($reseller);
        $afterCount = ReferralCode::query()->where('user_id', $reseller->id)->count();

        $this->assertSame(1, $beforeCount);
        $this->assertSame(1, $afterCount);
        $this->assertSame(
            'https://reseller.feederglobal.tech/auth/register?ref='.urlencode($existing->code),
            $summary['referral_link']
        );
        $this->assertStringContainsString('ref='.urlencode($existing->code), (string) $summary['referral_link']);
    }

    /**
     * @param  list<string>  $permissionSlugs
     */
    private function makeResellerWithPermission(array $permissionSlugs): User
    {
        $portal = Portal::query()->firstOrCreate(
            ['code' => PortalCode::RESELLER->value],
            [
                'uuid' => (string) Str::uuid(),
                'name' => 'Reseller Portal',
                'subdomain' => 'reseller-'.Str::lower(Str::random(4)),
                'description' => 'Reseller Portal',
                'is_active' => true,
            ]
        );

        $company = Company::query()->create([
            'uuid' => (string) Str::uuid(),
            'portal_id' => $portal->id,
            'name' => 'Reseller Co '.Str::lower(Str::random(4)),
            'email' => 'reseller-'.Str::uuid().'@feeder.local',
            'phone' => '077'.random_int(100000, 999999),
            'registration_number' => 'REG-'.Str::random(6),
            'status' => CompanyStatus::ACTIVE->value,
        ]);

        $user = User::query()->create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'email' => 'owner-'.Str::uuid().'@feeder.local',
            'phone' => '077'.random_int(1000000, 9999999),
            'password' => Hash::make('password'),
            'user_type' => UserType::OWNER->value,
            'status' => UserStatus::ACTIVE->value,
            'phone_verified_at' => now(),
        ]);

        $company->forceFill(['owner_user_id' => $user->id])->save();
        $this->configureResellerCompany($company, ['lk']);
        $this->attachPermissions($user, $portal, $permissionSlugs);

        return $user->fresh(['company', 'referralCode']);
    }

    private function makeResellerUser(UserStatus $status): User
    {
        $portal = Portal::query()->firstOrCreate(
            ['code' => PortalCode::RESELLER->value],
            [
                'uuid' => (string) Str::uuid(),
                'name' => 'Reseller Portal',
                'subdomain' => 'reseller-'.Str::lower(Str::random(4)),
                'description' => 'Reseller Portal',
                'is_active' => true,
            ]
        );

        $company = Company::query()->create([
            'uuid' => (string) Str::uuid(),
            'portal_id' => $portal->id,
            'name' => 'Team Member Co '.Str::lower(Str::random(4)),
            'email' => 'member-'.Str::uuid().'@feeder.local',
            'phone' => '076'.random_int(100000, 999999),
            'registration_number' => 'REG-'.Str::random(6),
            'status' => CompanyStatus::ACTIVE->value,
        ]);

        $user = User::query()->create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'email' => 'member-'.Str::uuid().'@feeder.local',
            'phone' => '076'.random_int(1000000, 9999999),
            'password' => Hash::make('password'),
            'user_type' => UserType::OWNER->value,
            'status' => $status->value,
            'phone_verified_at' => now(),
        ]);

        $company->forceFill(['owner_user_id' => $user->id])->save();

        return $user->fresh(['company']);
    }

    /**
     * @param  list<string>  $permissionSlugs
     */
    private function attachPermissions(User $user, Portal $portal, array $permissionSlugs): void
    {
        $role = Role::query()->firstOrCreate(
            [
                'portal_id' => $portal->id,
                'slug' => 'test-role-'.Str::lower(Str::random(6)),
            ],
            [
                'uuid' => (string) Str::uuid(),
                'company_id' => $user->company_id,
                'name' => 'Test Role',
                'description' => 'Test',
                'is_system' => false,
            ]
        );

        foreach ($permissionSlugs as $slug) {
            $permission = Permission::query()->firstOrCreate(
                [
                    'portal_id' => $portal->id,
                    'slug' => $slug,
                ],
                [
                    'uuid' => (string) Str::uuid(),
                    'module' => 'Dashboard',
                    'group' => 'Dashboard',
                    'name' => $slug,
                    'sort_order' => 1,
                ]
            );
            $role->permissions()->syncWithoutDetaching([$permission->id]);
            $user->directPermissions()->syncWithoutDetaching([
                $permission->id => ['allowed' => true],
            ]);
        }

        if ($user->role_id === null) {
            $user->forceFill(['role_id' => $role->id])->save();
        }
    }

    private function myTeamSection(string $html): string
    {
        $start = strpos($html, 'My Team');
        $this->assertNotFalse($start, 'My Team section was not found in the dashboard response.');

        $end = strpos($html, 'Top Selling Products', $start);
        $this->assertNotFalse($end, 'Top Selling Products marker was not found after My Team.');

        return substr($html, $start, $end - $start);
    }

    private function assertTeamCount(string $sectionHtml, string $label, int $expected): void
    {
        // Bind each label to the nearest preceding h4 without crossing another h4.
        $pattern = '/>([0-9,]+)<\/h4>(?:(?!<\/h4>).)*?<span[^>]*>\s*'
            .preg_quote($label, '/')
            .'\s*<\/span>/s';

        $this->assertSame(
            1,
            preg_match($pattern, $sectionHtml, $matches),
            "Failed to locate My Team count for {$label}"
        );
        $this->assertSame($expected, (int) str_replace(',', '', $matches[1]));
    }
}
