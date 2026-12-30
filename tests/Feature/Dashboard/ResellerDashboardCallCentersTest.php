<?php

namespace Tests\Feature\Dashboard;

use App\Services\Dashboard\ResellerDashboardCallCentersService;
use Feeder\Core\Enums\CompanyStatus;
use Feeder\Core\Enums\OrderStatus;
use Feeder\Core\Enums\PortalCode;
use Feeder\Core\Enums\ProductStatus;
use Feeder\Core\Enums\UserStatus;
use Feeder\Core\Enums\UserType;
use Feeder\Core\Models\Company;
use Feeder\Core\Models\Customer;
use Feeder\Core\Models\Order;
use Feeder\Core\Models\OrderStatusHistory;
use Feeder\Core\Models\Permission;
use Feeder\Core\Models\Portal;
use Feeder\Core\Models\Product;
use Feeder\Core\Models\ProductCategory;
use Feeder\Core\Models\ProductVariant;
use Feeder\Core\Models\Role;
use Feeder\Core\Models\User;
use Feeder\Core\Models\UserProfile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Support\SetsUpMarketData;
use Tests\Support\UsesMysqlTestDatabase;
use Tests\TestCase;

class ResellerDashboardCallCentersTest extends TestCase
{
    use SetsUpMarketData;
    use UsesMysqlTestDatabase;

    private Role $ccaRole;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpMysqlTestDatabase();
        $this->seedMarketLookups();
        config(['cache.default' => 'array']);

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

        $this->ccaRole = Role::query()->firstOrCreate(
            ['portal_id' => $portal->id, 'slug' => 'call-center-agent'],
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

    public function test_card_lists_company_agents_with_assigned_workload_and_excludes_other_resellers(): void
    {
        $reseller = $this->makeResellerWithPermission(['dashboard.view']);
        $other = $this->makeResellerWithPermission(['dashboard.view']);
        $agent = $this->makeCca($reseller->company, 'Nimali', 'Perera');
        $foreignAgent = $this->makeCca($other->company, 'Foreign', 'Agent');
        $supplier = $this->makeSupplierUser();
        $variant = $this->makeVariant($supplier);

        $this->makeAssignedOrder($reseller, $supplier, $variant, $agent, OrderStatus::PENDING);
        $this->makeAssignedOrder($reseller, $supplier, $variant, $agent, OrderStatus::PENDING);
        $this->makeAssignedOrder($reseller, $supplier, $variant, $agent, OrderStatus::FIRST_ATTEMPT);
        $this->makeAssignedOrder($reseller, $supplier, $variant, $agent, OrderStatus::SECOND_ATTEMPT);
        $this->makeAssignedOrder($reseller, $supplier, $variant, $agent, OrderStatus::THIRD_ATTEMPT);
        $confirmed = $this->makeAssignedOrder($reseller, $supplier, $variant, $agent, OrderStatus::CONFIRMED);
        $cancelled = $this->makeAssignedOrder($reseller, $supplier, $variant, $agent, OrderStatus::CANCELLED);
        $this->recordDecision($confirmed, $agent, OrderStatus::CONFIRMED);
        $this->recordDecision($cancelled, $agent, OrderStatus::CANCELLED);
        $this->recordDecision($confirmed, $agent, OrderStatus::CONFIRMED);

        $this->makeAssignedOrder($other, $supplier, $variant, $foreignAgent, OrderStatus::PENDING);
        $this->makeAssignedOrder($other, $supplier, $variant, $foreignAgent, OrderStatus::CONFIRMED);

        $payload = app(ResellerDashboardCallCentersService::class)->for($reseller, []);
        $this->assertNotNull($payload['rows']);
        $this->assertCount(1, $payload['rows']);
        $row = $payload['rows']->items()[0];
        $this->assertSame('Nimali Perera', $row['name']);
        $this->assertSame(2, $row['pending']);
        $this->assertSame(1, $row['first_attempt']);
        $this->assertSame(1, $row['second_attempt']);
        $this->assertSame(1, $row['third_attempt']);
        $this->assertSame(1, $row['confirmed']);
        $this->assertSame(50.0, $row['success_rate']);

        $response = $this->actingAs($reseller)->get(route('dashboard'));
        $response->assertOk();
        $section = $this->callCentersSection((string) $response->getContent());
        $this->assertStringContainsString('Nimali Perera', $section);
        $this->assertStringContainsString('50.0%', $section);
        $this->assertStringNotContainsString('Foreign Agent', $section);
        $this->assertStringNotContainsString('Casablanca Team', $section);
        $this->assertStringNotContainsString('Rabat Team', $section);
    }

    public function test_empty_company_and_missing_permission_do_not_show_mock_or_foreign_rows(): void
    {
        $emptyReseller = $this->makeResellerWithPermission(['dashboard.view']);
        $empty = $this->actingAs($emptyReseller)->get(route('dashboard'));
        $empty->assertOk();
        $emptySection = $this->callCentersSection((string) $empty->getContent());
        $this->assertStringContainsString('No call centers are configured for your company.', $emptySection);
        $this->assertStringNotContainsString('Casablanca Team', $emptySection);

        $restricted = $this->makeResellerWithPermission([]);
        $agent = $this->makeCca($restricted->company, 'Hidden', 'Agent');
        $supplier = $this->makeSupplierUser();
        $this->makeAssignedOrder($restricted, $supplier, $this->makeVariant($supplier), $agent, OrderStatus::PENDING);

        $payload = app(ResellerDashboardCallCentersService::class)->for($restricted, []);
        $this->assertNull($payload['rows']);
        $this->assertSame('Call centers are unavailable.', $payload['message']);

        $response = $this->actingAs($restricted)->get(route('dashboard'));
        $response->assertOk();
        $section = $this->callCentersSection((string) $response->getContent());
        $this->assertStringContainsString('Call centers are unavailable.', $section);
        $this->assertStringNotContainsString('Hidden Agent', $section);
        $response->assertDontSee('resellerCourierPerformanceCard', false);
    }

    public function test_company_without_market_still_lists_its_call_centers(): void
    {
        $reseller = $this->makeResellerWithPermission(['dashboard.view'], []);
        $this->makeCca($reseller->company, 'Marketless', 'Agent');

        $payload = app(ResellerDashboardCallCentersService::class)->for($reseller, []);
        $this->assertCount(1, $payload['rows']);
        $this->assertSame('Marketless Agent', $payload['rows']->items()[0]['name']);

        $response = $this->actingAs($reseller)->get(route('dashboard'));
        $response->assertOk();
        $response->assertSee('Marketless Agent');
        $response->assertSee('No market is configured for your company.');
    }

    public function test_search_filters_agents_inside_the_authenticated_company(): void
    {
        $reseller = $this->makeResellerWithPermission(['dashboard.view']);
        $this->makeCca($reseller->company, 'Alpha', 'Agent');
        $this->makeCca($reseller->company, 'Beta', 'Agent');

        $filtered = app(ResellerDashboardCallCentersService::class)->for($reseller, ['cc_search' => 'Alpha']);
        $this->assertCount(1, $filtered['rows']);
        $this->assertSame('Alpha Agent', $filtered['rows']->items()[0]['name']);

        $response = $this->actingAs($reseller)->get(route('dashboard', ['cc_search' => 'Beta']));
        $response->assertOk();
        $section = $this->callCentersSection((string) $response->getContent());
        $this->assertStringContainsString('Beta Agent', $section);
        $this->assertStringNotContainsString('Alpha Agent', $section);
    }

    private function callCentersSection(string $html): string
    {
        $start = strpos($html, 'id="call-centers"');
        $this->assertNotFalse($start);

        $end = strpos($html, 'resellerCourierPerformanceCard', $start);
        if ($end === false) {
            $end = strlen($html);
        }

        return substr($html, $start, $end - $start);
    }

    /**
     * @param  list<string>  $permissionSlugs
     * @param  list<string>  $marketCodes
     */
    private function makeResellerWithPermission(array $permissionSlugs, array $marketCodes = ['lk']): User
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
        $this->configureResellerCompany($company, $marketCodes);
        $this->attachPermissions($user, $portal, $permissionSlugs);

        return $user->fresh(['company']);
    }

    private function makeCca(Company $company, string $firstName, string $lastName): User
    {
        $user = User::query()->create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'role_id' => $this->ccaRole->id,
            'user_type' => UserType::EMPLOYEE->value,
            'email' => 'cca-'.Str::uuid().'@feeder.local',
            'phone' => '077'.random_int(1000000, 9999999),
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

        return $user->fresh(['profile', 'role.portal', 'company']);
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

    private function makeSupplierUser(): User
    {
        $portal = Portal::query()->firstOrCreate(
            ['code' => PortalCode::SUPPLIER->value],
            [
                'uuid' => (string) Str::uuid(),
                'name' => 'Supplier Portal',
                'subdomain' => 'supplier-'.Str::lower(Str::random(4)),
                'description' => 'Supplier Portal',
                'is_active' => true,
            ]
        );

        $company = Company::query()->create([
            'uuid' => (string) Str::uuid(),
            'portal_id' => $portal->id,
            'name' => 'Supplier Co '.Str::lower(Str::random(4)),
            'email' => 'supplier-'.Str::uuid().'@feeder.local',
            'phone' => '075'.random_int(100000, 999999),
            'status' => CompanyStatus::ACTIVE->value,
            'operation_market_id' => $this->marketByCode('lk')->id,
        ]);

        $user = User::query()->create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'email' => 'supplier-user-'.Str::uuid().'@feeder.local',
            'phone' => '075'.random_int(1000000, 9999999),
            'password' => Hash::make('password'),
            'user_type' => UserType::OWNER->value,
            'status' => UserStatus::ACTIVE->value,
            'phone_verified_at' => now(),
        ]);

        $company->forceFill(['owner_user_id' => $user->id])->save();

        return $user;
    }

    private function makeVariant(User $supplier): ProductVariant
    {
        $category = ProductCategory::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'General',
            'slug' => 'general-'.Str::lower(Str::random(6)),
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $product = Product::query()->create([
            'uuid' => (string) Str::uuid(),
            'supplier_id' => $supplier->id,
            'category_id' => $category->id,
            'market_id' => $this->marketByCode('lk')->id,
            'name' => 'Product '.Str::upper(Str::random(5)),
            'slug' => 'product-'.Str::lower(Str::random(8)),
            'status' => ProductStatus::ACTIVE->value,
            'system_visible' => true,
            'web_visible' => true,
            'price_locked' => true,
            'created_by' => $supplier->id,
            'updated_by' => $supplier->id,
        ]);

        return ProductVariant::query()->create([
            'uuid' => (string) Str::uuid(),
            'product_id' => $product->id,
            'name' => 'Default',
            'barcode' => 'BC'.Str::upper(Str::random(10)),
            'cost' => 100.00,
            'selling_price' => 250.00,
            'weight' => 0.500,
            'company_commission' => 150.00,
            'is_active' => true,
            'created_by' => $supplier->id,
            'updated_by' => $supplier->id,
        ]);
    }

    private function makeAssignedOrder(
        User $reseller,
        User $supplier,
        ProductVariant $variant,
        User $agent,
        OrderStatus $status,
    ): Order {
        $countryId = $this->countryByIso('LK')->id;

        return Order::query()->create([
            'uuid' => (string) Str::uuid(),
            'order_number' => 'ORD-'.Str::upper(Str::random(8)),
            'source' => 'MANUAL',
            'status' => $status->value,
            'market_id' => $this->marketByCode('lk')->id,
            'currency_id' => $this->marketByCode('lk')->currency_id,
            'market_code_snapshot' => 'LK',
            'currency_code_snapshot' => 'LKR',
            'reseller_id' => $reseller->id,
            'reseller_company_id' => $reseller->company_id,
            'supplier_id' => $supplier->id,
            'customer_id' => Customer::query()->create([
                'uuid' => (string) Str::uuid(),
                'display_name' => 'Customer '.Str::random(4),
                'primary_country_id' => $countryId,
                'is_banned' => false,
            ])->id,
            'cca_id' => $agent->id,
            'available_in_pool' => false,
            'customer_name_snapshot' => 'Customer',
            'primary_phone_snapshot' => '070'.random_int(1000000, 9999999),
            'primary_phone_country_id' => $countryId,
            'items_subtotal' => 250,
            'customer_payable_amount' => 250,
            'created_by' => $reseller->id,
        ]);
    }

    private function recordDecision(Order $order, User $agent, OrderStatus $status): void
    {
        OrderStatusHistory::query()->create([
            'uuid' => (string) Str::uuid(),
            'order_id' => $order->id,
            'from_status' => OrderStatus::PENDING->value,
            'to_status' => $status->value,
            'changed_by' => $agent->id,
            'changed_by_company_id' => $agent->company_id,
        ]);
    }
}
