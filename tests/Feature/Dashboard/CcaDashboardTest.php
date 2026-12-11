<?php

namespace Tests\Feature\Dashboard;

use App\Services\Dashboard\CcaDashboardService;
use Carbon\CarbonImmutable;
use Feeder\Core\Authorization\Services\MenuService;
use Feeder\Core\Enums\CompanyStatus;
use Feeder\Core\Enums\OrderStatus;
use Feeder\Core\Enums\PortalCode;
use Feeder\Core\Enums\ProductStatus;
use Feeder\Core\Enums\UserStatus;
use Feeder\Core\Enums\UserType;
use Feeder\Core\Models\Company;
use Feeder\Core\Models\Customer;
use Feeder\Core\Models\Order;
use Feeder\Core\Models\OrderCcaAssignment;
use Feeder\Core\Models\OrderStatusHistory;
use Feeder\Core\Models\Permission;
use Feeder\Core\Models\Portal;
use Feeder\Core\Models\Product;
use Feeder\Core\Models\ProductCategory;
use Feeder\Core\Models\ProductVariant;
use Feeder\Core\Models\Role;
use Feeder\Core\Models\User;
use Feeder\Core\Models\UserProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Support\SetsUpMarketData;
use Tests\Support\UsesMysqlTestDatabase;
use Tests\TestCase;

class CcaDashboardTest extends TestCase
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

    public function test_cca_login_redirects_to_dedicated_cca_dashboard_and_visiting_standard_dashboard_redirects(): void
    {
        $owner = $this->makeOwner(['dashboard.view', 'orders.view']);
        $cca = $this->makeCca($owner->company_id, '0778001001', '75.00', ['orders.view']);

        $this->post(route('login.store'), [
            'identifier' => $cca->phone,
            'password' => 'password',
        ])->assertRedirect(route('cca.dashboard'));

        $this->actingAs($cca)
            ->get(route('dashboard'))
            ->assertRedirect(route('cca.dashboard'));

        $this->actingAs($cca)
            ->get(route('cca.dashboard'))
            ->assertOk()
            ->assertSee('Call Center Agent Workspace', false)
            ->assertSee('75.00', false)
            ->assertSee('Commission tracking not yet enabled', false)
            ->assertDontSee('Total Sales', false);
    }

    public function test_reseller_owner_retains_standard_dashboard_and_cannot_access_cca_dashboard(): void
    {
        $owner = $this->makeOwner(['dashboard.view', 'orders.view']);

        $this->actingAs($owner)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Orders Overview', false);

        $this->actingAs($owner)
            ->get(route('cca.dashboard'))
            ->assertForbidden();
    }

    public function test_cca_workload_metrics_exclude_other_ccas_pool_and_other_companies(): void
    {
        $ownerA = $this->makeOwner(['dashboard.view', 'orders.view']);
        $ownerB = $this->makeOwner(['dashboard.view', 'orders.view']);

        $ccaA1 = $this->makeCca($ownerA->company_id, '0778002001', '50.00', ['orders.view']);
        $ccaA2 = $this->makeCca($ownerA->company_id, '0778002002', '60.00', ['orders.view']);
        $ccaB1 = $this->makeCca($ownerB->company_id, '0778002003', '70.00', ['orders.view']);

        $supplier = $this->makeSupplierUser();
        $variant = $this->makeVariant($supplier);

        // ccaA1 active orders
        $this->makeOrder($ownerA, $supplier, $variant, ['cca_id' => $ccaA1->id, 'status' => OrderStatus::PENDING->value]);
        $this->makeOrder($ownerA, $supplier, $variant, ['cca_id' => $ccaA1->id, 'status' => OrderStatus::PENDING->value]);
        $this->makeOrder($ownerA, $supplier, $variant, ['cca_id' => $ccaA1->id, 'status' => OrderStatus::FIRST_ATTEMPT->value]);
        $this->makeOrder($ownerA, $supplier, $variant, ['cca_id' => $ccaA1->id, 'status' => OrderStatus::SECOND_ATTEMPT->value]);
        $this->makeOrder($ownerA, $supplier, $variant, ['cca_id' => $ccaA1->id, 'status' => OrderStatus::THIRD_ATTEMPT->value]);
        $this->makeOrder($ownerA, $supplier, $variant, ['cca_id' => $ccaA1->id, 'status' => OrderStatus::HOLD->value]);
        $this->makeOrder($ownerA, $supplier, $variant, ['cca_id' => $ccaA1->id, 'status' => OrderStatus::CONFIRMED->value]);

        // ccaA1 non-active statuses (must not inflate active workload)
        $this->makeOrder($ownerA, $supplier, $variant, ['cca_id' => $ccaA1->id, 'status' => OrderStatus::CANCELLED->value]);
        $this->makeOrder($ownerA, $supplier, $variant, ['cca_id' => $ccaA1->id, 'status' => OrderStatus::DISPATCHED->value]);

        // Pool / unassigned / other CCA / other company noise
        $this->makeOrder($ownerA, $supplier, $variant, ['cca_id' => null, 'available_in_pool' => true, 'status' => OrderStatus::PENDING->value]);
        $this->makeOrder($ownerA, $supplier, $variant, ['cca_id' => $ccaA2->id, 'status' => OrderStatus::PENDING->value]);
        $this->makeOrder($ownerB, $supplier, $variant, ['cca_id' => $ccaB1->id, 'status' => OrderStatus::PENDING->value]);

        $data = app(CcaDashboardService::class)->dashboardDataFor($ccaA1);

        $this->assertSame([
            'total_active' => 7,
            'pending' => 2,
            'first_attempt' => 1,
            'second_attempt' => 1,
            'third_attempt' => 1,
            'attempts_total' => 3,
            'hold' => 1,
            'confirmed' => 1,
        ], $data['workload']);

        $this->assertSame(1, $data['pool']['available_count']);
    }

    public function test_historical_activity_attributes_by_actor_and_timestamps_without_double_counting(): void
    {
        $owner = $this->makeOwner(['dashboard.view', 'orders.view']);
        $cca1 = $this->makeCca($owner->company_id, '0778003001', '80.00', ['orders.view']);
        $cca2 = $this->makeCca($owner->company_id, '0778003002', '80.00', ['orders.view']);

        $supplier = $this->makeSupplierUser();
        $variant = $this->makeVariant($supplier);

        $order1 = $this->makeOrder($owner, $supplier, $variant, ['cca_id' => $cca2->id, 'status' => OrderStatus::CONFIRMED->value]);
        $order2 = $this->makeOrder($owner, $supplier, $variant, ['cca_id' => $cca1->id, 'status' => OrderStatus::CANCELLED->value]);

        $now = CarbonImmutable::now((string) config('app.timezone', 'UTC'));
        $lastMonth = $now->subMonth();

        // cca1 confirmed order1 twice this month (even though later reassigned to cca2) — counts as 1 distinct confirmed order.
        OrderStatusHistory::query()->create([
            'order_id' => $order1->id,
            'from_status' => OrderStatus::PENDING->value,
            'to_status' => OrderStatus::FIRST_ATTEMPT->value,
            'changed_by' => $cca1->id,
            'created_at' => $now,
        ]);
        OrderStatusHistory::query()->create([
            'order_id' => $order1->id,
            'from_status' => OrderStatus::FIRST_ATTEMPT->value,
            'to_status' => OrderStatus::CONFIRMED->value,
            'changed_by' => $cca1->id,
            'created_at' => $now,
        ]);
        OrderStatusHistory::query()->create([
            'order_id' => $order1->id,
            'from_status' => OrderStatus::HOLD->value,
            'to_status' => OrderStatus::CONFIRMED->value,
            'changed_by' => $cca1->id,
            'created_at' => $now,
        ]);

        // cca1 cancelled order2 this month.
        OrderStatusHistory::query()->create([
            'order_id' => $order2->id,
            'from_status' => OrderStatus::PENDING->value,
            'to_status' => OrderStatus::CANCELLED->value,
            'changed_by' => $cca1->id,
            'created_at' => $now,
        ]);

        // Last-month history and other-CCA history must be excluded.
        OrderStatusHistory::query()->create([
            'order_id' => $order2->id,
            'from_status' => OrderStatus::PENDING->value,
            'to_status' => OrderStatus::CONFIRMED->value,
            'changed_by' => $cca1->id,
            'created_at' => $lastMonth,
        ]);
        OrderStatusHistory::query()->create([
            'order_id' => $order1->id,
            'from_status' => OrderStatus::PENDING->value,
            'to_status' => OrderStatus::CONFIRMED->value,
            'changed_by' => $cca2->id,
            'created_at' => $now,
        ]);

        OrderCcaAssignment::query()->create([
            'order_id' => $order1->id,
            'cca_id' => $cca1->id,
            'assigned_by' => $owner->id,
            'origin' => 'direct',
            'assigned_at' => $now,
        ]);

        $data = app(CcaDashboardService::class)->dashboardDataFor($cca1);

        $this->assertSame(1, $data['performance']['confirmed_orders']);
        $this->assertSame(1, $data['performance']['cancelled_orders']);
        $this->assertSame(1, $data['performance']['attempt_actions']);
        $this->assertSame(2, $data['performance']['orders_touched']);
        $this->assertSame(50.0, $data['performance']['confirmation_rate']);
        $this->assertCount(1, $data['recent_assignments']);
    }

    public function test_query_parameter_manipulation_cannot_override_cca_or_company_scope(): void
    {
        $ownerA = $this->makeOwner(['dashboard.view']);
        $ownerB = $this->makeOwner(['dashboard.view']);

        $ccaA = $this->makeCca($ownerA->company_id, '0778004001', '45.00', ['orders.view']);
        $ccaB = $this->makeCca($ownerB->company_id, '0778004002', '99.00', ['orders.view']);

        $supplier = $this->makeSupplierUser();
        $variant = $this->makeVariant($supplier);

        $foreignOrder = $this->makeOrder($ownerB, $supplier, $variant, [
            'cca_id' => $ccaB->id,
            'status' => OrderStatus::PENDING->value,
        ]);

        $response = $this->actingAs($ccaA)->get(route('cca.dashboard', [
            'cca_id' => $ccaB->id,
            'company_id' => $ownerB->company_id,
        ]));

        $response->assertOk()
            ->assertSee('45.00', false)
            ->assertDontSee('99.00', false)
            ->assertDontSee($foreignOrder->order_number, false);
    }

    public function test_cca_is_blocked_from_total_sales_financial_overview_and_settlement_invoices_even_with_dashboard_view(): void
    {
        $owner = $this->makeOwner(['dashboard.view']);
        $cca = $this->makeCca($owner->company_id, '0778005001', null, ['orders.view', 'dashboard.view']);

        $this->assertTrue($cca->fresh()->hasPermission('dashboard.view'));

        $this->actingAs($cca)->get(route('dashboard.total-sales'))->assertForbidden();
        $this->actingAs($cca)->get(route('finance.overview'))->assertForbidden();
        $this->actingAs($cca)->get(route('settlements.invoices.index'))->assertForbidden();

        // Sidebar menu must expose CCA dashboard and hide Financial Overview / Settlement Invoices.
        $menu = app(MenuService::class)->getResellerMenu($cca->fresh());
        $routes = [];
        foreach ($menu->getSections() as $section) {
            foreach ($section->getItems() as $item) {
                if ($item->getRoute() !== null) {
                    $routes[] = $item->getRoute();
                }
            }
        }

        $this->assertContains('cca.dashboard', $routes);
        $this->assertNotContains('dashboard', $routes);
        $this->assertNotContains('finance.overview', $routes);
        $this->assertNotContains('settlements.invoices.index', $routes);
    }

    public function test_missing_commission_rate_displays_honest_not_configured_state_without_fabricated_earnings(): void
    {
        $owner = $this->makeOwner(['dashboard.view']);
        $cca = $this->makeCca($owner->company_id, '0778006001', null, ['orders.view']);

        $data = app(CcaDashboardService::class)->dashboardDataFor($cca);

        $this->assertNull($data['commission']['configured_rate']);
        $this->assertFalse($data['commission']['ledger_enabled']);
        $this->assertSame('Commission tracking not yet enabled', $data['commission']['status_message']);

        $this->actingAs($cca)
            ->get(route('cca.dashboard'))
            ->assertOk()
            ->assertSee('Pending Earnings', false)
            ->assertSee('Not available yet', false)
            ->assertSee('Not configured', false)
            ->assertSee('Commission tracking not yet enabled', false);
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
            'name' => 'Supplier Co '.Str::random(5),
            'email' => 'supplier-'.Str::uuid().'@feeder.local',
            'phone' => '075'.random_int(100000, 999999),
            'status' => CompanyStatus::ACTIVE->value,
            'operation_market_id' => $this->marketByCode('lk')->id,
        ]);

        $user = User::query()->create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'user_type' => UserType::OWNER->value,
            'email' => 'supplier-'.Str::uuid().'@feeder.local',
            'phone' => '072'.random_int(1000000, 9999999),
            'password' => Hash::make('password'),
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
            'name' => 'CCA Test Category',
            'slug' => 'cca-test-category-'.Str::lower(Str::random(6)),
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $product = Product::query()->create([
            'uuid' => (string) Str::uuid(),
            'supplier_id' => $supplier->id,
            'category_id' => $category->id,
            'market_id' => $this->marketByCode('lk')->id,
            'name' => 'Test Product '.Str::random(4),
            'slug' => 'test-product-'.Str::lower(Str::random(8)),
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

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeOrder(User $owner, User $supplier, ProductVariant $variant, array $overrides = []): Order
    {
        $countryId = $this->countryByIso('LK')->id;
        $customer = Customer::query()->create([
            'uuid' => (string) Str::uuid(),
            'display_name' => 'Customer '.Str::random(4),
            'primary_country_id' => $countryId,
            'is_banned' => false,
        ]);

        return Order::query()->create(array_merge([
            'uuid' => (string) Str::uuid(),
            'order_number' => 'ORD-'.Str::upper(Str::random(8)),
            'source' => 'MANUAL',
            'status' => OrderStatus::PENDING->value,
            'market_id' => $this->marketByCode('lk')->id,
            'currency_id' => $this->marketByCode('lk')->currency_id,
            'market_code_snapshot' => 'LK',
            'currency_code_snapshot' => 'LKR',
            'reseller_id' => $owner->id,
            'reseller_company_id' => $owner->company_id,
            'supplier_id' => $supplier->id,
            'customer_id' => $customer->id,
            'available_in_pool' => false,
            'customer_name_snapshot' => $customer->display_name,
            'primary_phone_snapshot' => '077'.random_int(1000000, 9999999),
            'primary_phone_country_id' => $countryId,
            'items_subtotal' => 250,
            'customer_payable_amount' => 250,
            'created_by' => $owner->id,
        ], $overrides));
    }
}
