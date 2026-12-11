<?php

namespace Tests\Feature\Dashboard;

use App\Services\Dashboard\ResellerDashboardTotalSalesService;
use Carbon\CarbonImmutable;
use Feeder\Core\Enums\CompanyStatus;
use Feeder\Core\Enums\OrderStatus;
use Feeder\Core\Enums\PortalCode;
use Feeder\Core\Enums\ProductStatus;
use Feeder\Core\Enums\UserStatus;
use Feeder\Core\Enums\UserType;
use Feeder\Core\Models\Company;
use Feeder\Core\Models\Customer;
use Feeder\Core\Models\Market;
use Feeder\Core\Models\Order;
use Feeder\Core\Models\Permission;
use Feeder\Core\Models\Portal;
use Feeder\Core\Models\Product;
use Feeder\Core\Models\ProductCategory;
use Feeder\Core\Models\ProductVariant;
use Feeder\Core\Models\Role;
use Feeder\Core\Models\User;
use Feeder\Core\Support\MarketBusinessDateResolver;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Support\SetsUpMarketData;
use Tests\Support\UsesMysqlTestDatabase;
use Tests\TestCase;

class ResellerDashboardTotalSalesTest extends TestCase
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

    public function test_monthly_series_uses_delivered_orders_only_and_isolates_reseller_market_year(): void
    {
        $reseller = $this->makeResellerWithPermission(['dashboard.view'], ['lk', 'my']);
        $other = $this->makeResellerWithPermission(['dashboard.view'], ['lk']);
        $supplier = $this->makeSupplierUser();
        $variant = $this->makeVariant($supplier);
        $lk = $this->marketByCode('lk');
        $my = $this->marketByCode('my');
        $tz = app(MarketBusinessDateResolver::class)->timezoneFor($lk);

        $this->makeDeliveredOrder($reseller, $supplier, $variant, $lk, 1500, '2026-03-10 08:00:00', $tz);
        $this->makeDeliveredOrder($reseller, $supplier, $variant, $lk, 500, '2026-03-20 10:00:00', $tz);
        $this->makeDeliveredOrder($reseller, $supplier, $variant, $lk, 900, '2026-07-01 12:00:00', $tz);
        $this->makeDeliveredOrder($reseller, $supplier, $variant, $lk, 700, '2025-11-05 09:00:00', $tz);
        $this->makeDeliveredOrder($reseller, $supplier, $variant, $my, 2200, '2026-03-15 09:00:00', 'Asia/Kuala_Lumpur');

        // Excluded statuses / foreign reseller.
        $this->makeOrder($reseller, $supplier, $variant, $lk, [
            'status' => OrderStatus::DISPATCHED->value,
            'customer_payable_amount' => 999,
            'delivered_at' => null,
        ]);
        $this->makeOrder($reseller, $supplier, $variant, $lk, [
            'status' => OrderStatus::CANCELLED->value,
            'customer_payable_amount' => 888,
            'delivered_at' => CarbonImmutable::parse('2026-03-12 09:00:00', $tz)->utc(),
        ]);
        $this->makeOrder($reseller, $supplier, $variant, $lk, [
            'status' => OrderStatus::RETURNED->value,
            'customer_payable_amount' => 777,
            'returned_at' => CarbonImmutable::parse('2026-03-13 09:00:00', $tz)->utc(),
            'delivered_at' => null,
        ]);
        $this->makeDeliveredOrder($other, $supplier, $variant, $lk, 5000, '2026-03-18 09:00:00', $tz);

        $chart = app(ResellerDashboardTotalSalesService::class)
            ->chartFor($reseller, (int) $lk->id, 2026);

        $this->assertSame(2026, $chart['year']);
        $this->assertSame('LKR', $chart['market']['currency_code']);
        $this->assertSame(3, $chart['totals']['orders']);
        $this->assertSame(2900.0, $chart['totals']['sales']);
        $this->assertSame(12, count($chart['months']));
        $this->assertSame(2, $chart['months'][2]['orders']); // March
        $this->assertSame(2000.0, $chart['months'][2]['sales']);
        $this->assertSame(1, $chart['months'][6]['orders']); // July
        $this->assertSame(900.0, $chart['months'][6]['sales']);
        $this->assertSame(0, $chart['months'][0]['orders']);
        $this->assertSame(0.0, $chart['months'][0]['sales']);
        $this->assertContains(2026, $chart['years']);
        $this->assertContains(2025, $chart['years']);

        $malaysia = app(ResellerDashboardTotalSalesService::class)
            ->chartFor($reseller, (int) $my->id, 2026);
        $this->assertSame(1, $malaysia['totals']['orders']);
        $this->assertSame(2200.0, $malaysia['totals']['sales']);
        $this->assertSame('MYR', $malaysia['market']['currency_code']);
    }

    public function test_json_endpoint_and_dashboard_wire_year_market_controls(): void
    {
        $reseller = $this->makeResellerWithPermission(['dashboard.view'], ['lk', 'my']);
        $supplier = $this->makeSupplierUser();
        $variant = $this->makeVariant($supplier);
        $lk = $this->marketByCode('lk');
        $tz = app(MarketBusinessDateResolver::class)->timezoneFor($lk);

        $this->makeDeliveredOrder($reseller, $supplier, $variant, $lk, 1250.5, '2026-01-15 10:00:00', $tz);

        $dashboard = $this->actingAs($reseller)->get(route('dashboard'));
        $dashboard->assertOk();
        $dashboard->assertSee('id="resellerTotalSalesCard"', false);
        $dashboard->assertSee('data-live-total-sales="1"', false);
        $dashboard->assertSee('totalSalesYearToggle', false);
        $dashboard->assertSee('totalSalesMarketToggle', false);
        $dashboard->assertSee('LKR', false);
        $dashboard->assertSee('Year 2026', false);
        $dashboard->assertSee('data-year="2026"', false);
        $dashboard->assertSee('total-sales-market-option', false);

        $json = $this->actingAs($reseller)
            ->getJson(route('dashboard.total-sales', [
                'year' => 2026,
                'market_id' => $lk->id,
            ]))
            ->assertOk()
            ->assertJsonPath('data.year', 2026)
            ->assertJsonPath('data.market.currency_code', 'LKR')
            ->assertJsonPath('data.totals.orders', 1)
            ->assertJsonPath('data.totals.sales', 1250.5)
            ->json('data');

        $this->assertCount(12, $json['months']);
        $this->assertSame(1, $json['months'][0]['orders']);
        $this->assertSame(1250.5, $json['months'][0]['sales']);
    }

    public function test_empty_year_returns_zero_months_and_foreign_market_is_rejected(): void
    {
        $reseller = $this->makeResellerWithPermission(['dashboard.view'], ['lk']);
        $other = $this->makeResellerWithPermission(['dashboard.view'], ['my']);
        $lk = $this->marketByCode('lk');
        $my = $this->marketByCode('my');

        $chart = app(ResellerDashboardTotalSalesService::class)
            ->chartFor($reseller, (int) $lk->id, 2024);

        $this->assertSame(0, $chart['totals']['orders']);
        $this->assertSame(0.0, $chart['totals']['sales']);
        foreach ($chart['months'] as $month) {
            $this->assertSame(0, $month['orders']);
            $this->assertSame(0.0, $month['sales']);
        }

        $this->actingAs($reseller)
            ->getJson(route('dashboard.total-sales', [
                'year' => 2026,
                'market_id' => $my->id,
            ]))
            ->assertStatus(422);

        $this->actingAs($other)
            ->getJson(route('dashboard.total-sales', [
                'year' => 2026,
                'market_id' => $lk->id,
            ]))
            ->assertStatus(422);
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

    private function makeDeliveredOrder(
        User $reseller,
        User $supplier,
        ProductVariant $variant,
        Market $market,
        float $amount,
        string $localDeliveredAt,
        string $timezone,
    ): Order {
        $deliveredAt = CarbonImmutable::parse($localDeliveredAt, $timezone)->utc();

        return $this->makeOrder($reseller, $supplier, $variant, $market, [
            'status' => OrderStatus::DELIVERED->value,
            'customer_payable_amount' => $amount,
            'delivered_at' => $deliveredAt,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeOrder(
        User $reseller,
        User $supplier,
        ProductVariant $variant,
        Market $market,
        array $overrides = [],
    ): Order {
        $market->loadMissing(['country', 'currency']);
        $countryIso = strtoupper((string) ($market->country?->iso_code ?: 'LK'));
        $countryId = $this->countryByIso($countryIso)->id;
        $currencyId = (int) $market->currency_id;

        return Order::query()->create(array_merge([
            'uuid' => (string) Str::uuid(),
            'order_number' => 'ORD-'.Str::upper(Str::random(8)),
            'source' => 'MANUAL',
            'status' => OrderStatus::PENDING->value,
            'market_id' => $market->id,
            'currency_id' => $currencyId,
            'market_code_snapshot' => strtoupper((string) $market->code),
            'currency_code_snapshot' => strtoupper((string) ($market->currency?->iso_code ?? 'LKR')),
            'reseller_id' => $reseller->id,
            'reseller_company_id' => $reseller->company_id,
            'supplier_id' => $supplier->id,
            'customer_id' => $this->makeCustomer($countryId)->id,
            'available_in_pool' => false,
            'customer_name_snapshot' => 'Customer',
            'primary_phone_snapshot' => '070'.random_int(1000000, 9999999),
            'primary_phone_country_id' => $countryId,
            'items_subtotal' => 250,
            'customer_payable_amount' => 250,
            'created_by' => $reseller->id,
        ], $overrides));
    }

    private function makeCustomer(int $countryId): Customer
    {
        return Customer::query()->create([
            'uuid' => (string) Str::uuid(),
            'display_name' => 'Customer '.Str::random(4),
            'primary_country_id' => $countryId,
            'is_banned' => false,
        ]);
    }
}
