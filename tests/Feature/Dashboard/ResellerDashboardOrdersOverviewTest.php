<?php

namespace Tests\Feature\Dashboard;

use App\Services\Dashboard\ResellerDashboardOrdersOverviewService;
use Feeder\Core\Enums\CompanyStatus;
use Feeder\Core\Enums\OrderStatus;
use Feeder\Core\Enums\PortalCode;
use Feeder\Core\Enums\ProductStatus;
use Feeder\Core\Enums\SupplierFulfillmentStatus;
use Feeder\Core\Enums\UserStatus;
use Feeder\Core\Enums\UserType;
use Feeder\Core\Models\Company;
use Feeder\Core\Models\Customer;
use Feeder\Core\Models\Order;
use Feeder\Core\Models\OrderFulfillment;
use Feeder\Core\Models\Permission;
use Feeder\Core\Models\Portal;
use Feeder\Core\Models\Product;
use Feeder\Core\Models\ProductCategory;
use Feeder\Core\Models\ProductVariant;
use Feeder\Core\Models\Role;
use Feeder\Core\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Support\SetsUpMarketData;
use Tests\Support\UsesMysqlTestDatabase;
use Tests\TestCase;

class ResellerDashboardOrdersOverviewTest extends TestCase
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

    public function test_overview_counts_match_workflow_definitions_and_exclude_other_resellers(): void
    {
        $reseller = $this->makeResellerWithPermission(['dashboard.view']);
        $other = $this->makeResellerWithPermission(['dashboard.view']);
        $supplier = $this->makeSupplierUser();
        $variant = $this->makeVariant($supplier);

        $this->makeOrder($reseller, $supplier, $variant, ['status' => OrderStatus::PENDING->value]);
        $this->makeOrder($reseller, $supplier, $variant, ['status' => OrderStatus::HOLD->value]);
        $this->makeOrder($reseller, $supplier, $variant, ['status' => OrderStatus::CONFIRMED->value]);
        $confirmedOos = $this->makeOrder($reseller, $supplier, $variant, [
            'status' => OrderStatus::CONFIRMED->value,
        ]);
        $this->makeActiveFulfillment($confirmedOos, SupplierFulfillmentStatus::OUT_OF_STOCK);
        $this->makeOrder($reseller, $supplier, $variant, ['status' => OrderStatus::PRINT->value]);
        $this->makeOrder($reseller, $supplier, $variant, ['status' => OrderStatus::PRINTED->value]);
        $this->makeOrder($reseller, $supplier, $variant, ['status' => OrderStatus::PACKING->value]);
        $this->makeOrder($reseller, $supplier, $variant, ['status' => OrderStatus::DISPATCHED->value]);
        $this->makeOrder($reseller, $supplier, $variant, ['status' => OrderStatus::CANCELLED->value]);
        $this->makeOrder($reseller, $supplier, $variant, ['status' => OrderStatus::RETURNED->value]);

        // Foreign reseller noise must never affect counts.
        $this->makeOrder($other, $supplier, $variant, ['status' => OrderStatus::PENDING->value]);
        $this->makeOrder($other, $supplier, $variant, ['status' => OrderStatus::CONFIRMED->value]);
        $this->makeOrder($other, $supplier, $variant, ['status' => OrderStatus::PRINT->value]);
        $this->makeOrder($other, $supplier, $variant, ['status' => OrderStatus::PACKING->value]);
        $this->makeOrder($other, $supplier, $variant, ['status' => OrderStatus::DISPATCHED->value]);
        $foreignOos = $this->makeOrder($other, $supplier, $variant, [
            'status' => OrderStatus::CONFIRMED->value,
        ]);
        $this->makeActiveFulfillment($foreignOos, SupplierFulfillmentStatus::OUT_OF_STOCK);

        $counts = app(ResellerDashboardOrdersOverviewService::class)->countsFor($reseller);

        $this->assertSame([
            'call_center' => 4, // PENDING + HOLD + 2 CONFIRMED
            'confirmed' => 2,
            'printing' => 2, // PRINT + PRINTED
            'packaging' => 1,
            'dispatch' => 1,
            'out_of_stock' => 1,
        ], $counts);

        $response = $this->actingAs($reseller)->get(route('dashboard'));
        $response->assertOk();
        $response->assertSee('Orders Overview', false);

        $overview = $this->ordersOverviewSection((string) $response->getContent());
        $this->assertOverviewCount($overview, 'Call Center', 4);
        $this->assertOverviewCount($overview, 'Confirmed', 2);
        $this->assertOverviewCount($overview, 'Printing', 2);
        $this->assertOverviewCount($overview, 'Packaging', 1);
        $this->assertOverviewCount($overview, 'Dispatch', 1);
        $this->assertOverviewCount($overview, 'Out of Stock', 1);
        $this->assertStringNotContainsString('2554', $overview);
        $this->assertStringNotContainsString('5517', $overview);
        $this->assertStringNotContainsString('5466', $overview);
    }

    public function test_empty_categories_display_zero_on_dashboard(): void
    {
        $reseller = $this->makeResellerWithPermission(['dashboard.view']);

        $counts = app(ResellerDashboardOrdersOverviewService::class)->countsFor($reseller);
        $this->assertSame([
            'call_center' => 0,
            'confirmed' => 0,
            'printing' => 0,
            'packaging' => 0,
            'dispatch' => 0,
            'out_of_stock' => 0,
        ], $counts);

        $response = $this->actingAs($reseller)->get(route('dashboard'));
        $response->assertOk();

        $overview = $this->ordersOverviewSection((string) $response->getContent());
        $this->assertOverviewCount($overview, 'Call Center', 0);
        $this->assertOverviewCount($overview, 'Confirmed', 0);
        $this->assertOverviewCount($overview, 'Printing', 0);
        $this->assertOverviewCount($overview, 'Packaging', 0);
        $this->assertOverviewCount($overview, 'Dispatch', 0);
        $this->assertOverviewCount($overview, 'Out of Stock', 0);
    }

    private function ordersOverviewSection(string $html): string
    {
        $start = strpos($html, 'Orders Overview');
        $this->assertNotFalse($start);

        $end = strpos($html, 'Call Center Overview', $start);
        $this->assertNotFalse($end);

        return substr($html, $start, $end - $start);
    }

    private function assertOverviewCount(string $overviewHtml, string $label, int $expected): void
    {
        $pattern = '/'.preg_quote($label, '/').'.*?fs-26 fw-bold mb-10 lh-1">([0-9,]+)</s';
        $this->assertSame(
            1,
            preg_match($pattern, $overviewHtml, $matches),
            "Failed to locate Orders Overview count for {$label}"
        );
        $this->assertSame($expected, (int) str_replace(',', '', $matches[1]));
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

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeOrder(User $reseller, User $supplier, ProductVariant $variant, array $overrides = []): Order
    {
        $countryId = $this->countryByIso('LK')->id;

        return Order::query()->create(array_merge([
            'uuid' => (string) Str::uuid(),
            'order_number' => 'ORD-'.Str::upper(Str::random(8)),
            'source' => 'MANUAL',
            'status' => OrderStatus::PENDING->value,
            'market_id' => $this->marketByCode('lk')->id,
            'currency_id' => $this->marketByCode('lk')->currency_id,
            'market_code_snapshot' => 'LK',
            'currency_code_snapshot' => 'LKR',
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

    private function makeActiveFulfillment(Order $order, SupplierFulfillmentStatus $status): OrderFulfillment
    {
        return OrderFulfillment::query()->create([
            'uuid' => (string) Str::uuid(),
            'order_id' => $order->id,
            'status' => $status->value,
            'created_by' => $order->created_by,
            'updated_by' => $order->created_by,
        ]);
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
