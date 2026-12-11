<?php

namespace Tests\Feature\Dashboard;

use App\Services\Dashboard\ResellerDashboardIntroducerBonusTargetService;
use Carbon\CarbonImmutable;
use Feeder\Core\Enums\CompanyStatus;
use Feeder\Core\Enums\CourierReceiptImportRowMatchResult;
use Feeder\Core\Enums\CourierReceiptImportStatus;
use Feeder\Core\Enums\OrderStatus;
use Feeder\Core\Enums\PortalCode;
use Feeder\Core\Enums\ProductStatus;
use Feeder\Core\Enums\ShipmentStatus;
use Feeder\Core\Enums\UserStatus;
use Feeder\Core\Enums\UserType;
use Feeder\Core\Models\Company;
use Feeder\Core\Models\Courier;
use Feeder\Core\Models\CourierCity;
use Feeder\Core\Models\CourierReceiptImport;
use Feeder\Core\Models\CourierReceiptImportRow;
use Feeder\Core\Models\CourierService;
use Feeder\Core\Models\Customer;
use Feeder\Core\Models\Market;
use Feeder\Core\Models\Order;
use Feeder\Core\Models\Permission;
use Feeder\Core\Models\Portal;
use Feeder\Core\Models\Product;
use Feeder\Core\Models\ProductCategory;
use Feeder\Core\Models\ProductVariant;
use Feeder\Core\Models\Role;
use Feeder\Core\Models\Shipment;
use Feeder\Core\Models\User;
use Feeder\Core\Services\IntroducerBonus\IntroducerBonusMonthlySettlementService;
use Feeder\Core\Support\MarketBusinessDateResolver;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Support\SetsUpMarketData;
use Tests\Support\UsesMysqlTestDatabase;
use Tests\TestCase;

class ResellerDashboardIntroducerBonusTargetTest extends TestCase
{
    use SetsUpMarketData;
    use UsesMysqlTestDatabase;

    private const TEST_TARGET = 10;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpMysqlTestDatabase();
        $this->seedMarketLookups();
        config([
            'cache.default' => 'array',
            'feeder.introducer_bonus.monthly_own_order_target' => self::TEST_TARGET,
        ]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        $this->tearDownMysqlTestDatabase();

        parent::tearDown();
    }

    public function test_zero_partial_and_completed_progress_use_current_market_month_eligibility(): void
    {
        $reseller = $this->makeResellerWithPermission(['dashboard.view']);
        $other = $this->makeResellerWithPermission(['dashboard.view']);
        $supplier = $this->makeSupplierUser();
        $variant = $this->makeVariant($supplier);
        $lk = $this->marketByCode('lk');
        $tz = app(MarketBusinessDateResolver::class)->timezoneFor($lk);
        $courierSetup = $this->makeCourierSetup();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-03-20 12:00:00', $tz));

        // In-month qualifying own orders.
        $this->seedQualifyingOrder($reseller, $supplier, $variant, $lk, $courierSetup, '2026-03-05 10:00:00');
        $this->seedQualifyingOrder($reseller, $supplier, $variant, $lk, $courierSetup, '2026-03-18 09:00:00');
        $this->seedQualifyingOrder($reseller, $supplier, $variant, $lk, $courierSetup, '2026-03-19 11:00:00');
        $this->seedQualifyingOrder($reseller, $supplier, $variant, $lk, $courierSetup, '2026-03-20 08:00:00');

        // Outside current market month — must not count.
        $this->seedQualifyingOrder($reseller, $supplier, $variant, $lk, $courierSetup, '2026-02-28 18:00:00');
        $this->seedQualifyingOrder($reseller, $supplier, $variant, $lk, $courierSetup, '2026-04-01 00:30:00');

        // Other reseller noise — must not count.
        $this->seedQualifyingOrder($other, $supplier, $variant, $lk, $courierSetup, '2026-03-15 10:00:00');
        $this->seedQualifyingOrder($other, $supplier, $variant, $lk, $courierSetup, '2026-03-16 10:00:00');

        // Delivered without courier confirmation — must not count.
        $this->makeOrder($reseller, $supplier, $variant, $lk, [
            'status' => OrderStatus::DELIVERED->value,
            'delivered_at' => CarbonImmutable::parse('2026-03-12 09:00:00', $tz)->utc(),
        ]);

        $service = app(ResellerDashboardIntroducerBonusTargetService::class);

        $partial = $service->progressFor($reseller);
        $this->assertTrue($partial['available']);
        $this->assertSame('in_progress', $partial['status']);
        $this->assertSame(4, $partial['eligible_count']);
        $this->assertSame(6, $partial['remaining_count']);
        $this->assertSame(self::TEST_TARGET, $partial['target']);
        $this->assertSame(40, $partial['percent']);
        $this->assertFalse($partial['bypass_enabled']);
        $this->assertSame(
            'Complete 6 more orders to achieve the monthly target',
            $partial['message']
        );
        $this->assertSame(2026, $partial['period']['year']);
        $this->assertSame(3, $partial['period']['month']);

        $emptyReseller = $this->makeResellerWithPermission(['dashboard.view']);
        $zero = $service->progressFor($emptyReseller);
        $this->assertSame('in_progress', $zero['status']);
        $this->assertSame(0, $zero['eligible_count']);
        $this->assertSame(self::TEST_TARGET, $zero['remaining_count']);
        $this->assertSame(0, $zero['percent']);
        $this->assertSame(
            'Complete '.self::TEST_TARGET.' more orders to achieve the monthly target',
            $zero['message']
        );

        for ($i = 0; $i < 6; $i++) {
            $this->seedQualifyingOrder(
                $reseller,
                $supplier,
                $variant,
                $lk,
                $courierSetup,
                '2026-03-21 0'.$i.':00:00'
            );
        }

        $completed = $service->progressFor($reseller->fresh());
        $this->assertSame('completed', $completed['status']);
        $this->assertSame(10, $completed['eligible_count']);
        $this->assertSame(0, $completed['remaining_count']);
        $this->assertSame(100, $completed['percent']);
        $this->assertSame('Monthly target achieved', $completed['message']);

        // Over-target still shows completed at 100%.
        $this->seedQualifyingOrder($reseller, $supplier, $variant, $lk, $courierSetup, '2026-03-22 10:00:00');
        $over = $service->progressFor($reseller->fresh());
        $this->assertSame('completed', $over['status']);
        $this->assertSame(11, $over['eligible_count']);
        $this->assertSame(0, $over['remaining_count']);
        $this->assertSame(100, $over['percent']);

        $response = $this->actingAs($reseller)->get(route('dashboard'));
        $response->assertOk();
        $response->assertSee('Monthly target achieved', false);
        $response->assertSee('data-introducer-bonus-target-status="completed"', false);
        $response->assertSee('data-introducer-bonus-target-percent="100"', false);
        $response->assertDontSee('Complete 120 more orders', false);
        $response->assertDontSee('archieve', false);
    }

    public function test_bypass_shows_exempt_state_without_requiring_remaining_orders(): void
    {
        $reseller = $this->makeResellerWithPermission(['dashboard.view']);
        $supplier = $this->makeSupplierUser();
        $variant = $this->makeVariant($supplier);
        $lk = $this->marketByCode('lk');
        $tz = app(MarketBusinessDateResolver::class)->timezoneFor($lk);
        $courierSetup = $this->makeCourierSetup();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-03-20 12:00:00', $tz));

        $this->seedQualifyingOrder($reseller, $supplier, $variant, $lk, $courierSetup, '2026-03-10 10:00:00');
        $this->seedQualifyingOrder($reseller, $supplier, $variant, $lk, $courierSetup, '2026-03-11 10:00:00');

        $reseller->forceFill(['introducer_bonus_target_exception' => true])->save();

        $progress = app(ResellerDashboardIntroducerBonusTargetService::class)
            ->progressFor($reseller->fresh());

        $this->assertTrue($progress['bypass_enabled']);
        $this->assertSame('bypassed', $progress['status']);
        $this->assertSame(2, $progress['eligible_count']);
        $this->assertSame(0, $progress['remaining_count']);
        $this->assertSame(100, $progress['percent']);
        $this->assertStringContainsString('waived', $progress['message']);
        $this->assertStringNotContainsString('Complete ', $progress['message']);

        // Missing / false bypass must not be treated as enabled.
        $reseller->forceFill(['introducer_bonus_target_exception' => false])->save();
        $disabled = app(ResellerDashboardIntroducerBonusTargetService::class)
            ->progressFor($reseller->fresh());
        $this->assertFalse($disabled['bypass_enabled']);
        $this->assertSame('in_progress', $disabled['status']);
        $this->assertSame(8, $disabled['remaining_count']);
        $this->assertSame(20, $disabled['percent']);

        $reseller->forceFill(['introducer_bonus_target_exception' => true])->save();
        $response = $this->actingAs($reseller->fresh())->get(route('dashboard'));
        $response->assertOk();
        $response->assertSee('waived', false);
        $response->assertSee('data-introducer-bonus-target-status="bypassed"', false);
    }

    public function test_production_target_default_remains_one_thousand_and_settlement_target_helper_is_reused(): void
    {
        config(['feeder.introducer_bonus.monthly_own_order_target' => 0]);

        $this->assertSame(
            1000,
            IntroducerBonusMonthlySettlementService::TARGET_OWN_ORDERS
        );
        $this->assertSame(
            1000,
            app(IntroducerBonusMonthlySettlementService::class)->ownOrderTarget()
        );

        $reseller = $this->makeResellerWithPermission(['dashboard.view']);
        $progress = app(ResellerDashboardIntroducerBonusTargetService::class)->progressFor($reseller);

        $this->assertSame(1000, $progress['target']);
        $this->assertSame(1000, $progress['remaining_count']);
        $this->assertSame(
            'Complete 1000 more orders to achieve the monthly target',
            $progress['message']
        );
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
            'introducer_bonus_target_exception' => false,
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

        return $user->fresh(['company']);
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
     * @return array{courier: Courier, service: CourierService, city: CourierCity}
     */
    private function makeCourierSetup(): array
    {
        $courier = Courier::query()->create([
            'code' => 'IB'.strtoupper(substr(uniqid(), -4)),
            'name' => 'Introducer Bonus Courier',
            'is_active' => true,
        ]);

        $service = CourierService::query()->create([
            'courier_id' => $courier->id,
            'code' => 'STD',
            'name' => 'Standard',
            'external_service_id' => 'ext-'.Str::lower(Str::random(6)),
            'is_active' => true,
        ]);

        $city = CourierCity::query()->create([
            'courier_id' => $courier->id,
            'district_name' => 'Colombo',
            'city_name' => 'Colombo 03',
            'external_city_code' => 'CMB'.Str::upper(Str::random(4)),
            'external_district_code' => 'COL',
            'is_active' => true,
        ]);

        return compact('courier', 'service', 'city');
    }

    /**
     * @param  array{courier: Courier, service: CourierService, city: CourierCity}  $courierSetup
     */
    private function seedQualifyingOrder(
        User $reseller,
        User $supplier,
        ProductVariant $variant,
        Market $market,
        array $courierSetup,
        string $confirmedAtLocal,
    ): Order {
        $tz = app(MarketBusinessDateResolver::class)->timezoneFor($market);
        $confirmedAtUtc = CarbonImmutable::parse($confirmedAtLocal, $tz)->utc();

        $order = $this->makeOrder($reseller, $supplier, $variant, $market, [
            'status' => OrderStatus::DELIVERED->value,
            'delivered_at' => $confirmedAtUtc,
        ]);

        $tracking = 'TRK'.$order->id;
        $shipment = Shipment::query()->create([
            'uuid' => (string) Str::uuid(),
            'order_id' => $order->id,
            'supplier_id' => $supplier->id,
            'courier_id' => $courierSetup['courier']->id,
            'courier_service_id' => $courierSetup['service']->id,
            'courier_city_id' => $courierSetup['city']->id,
            'tracking_number' => $tracking,
            'currency_id' => $market->currency_id,
            'status' => ShipmentStatus::BOOKED->value,
        ]);

        $import = CourierReceiptImport::query()->create([
            'uuid' => (string) Str::uuid(),
            'courier_service_id' => $courierSetup['service']->id,
            'uploaded_by' => $supplier->id,
            'original_filename' => 'receipt-'.$order->id.'.csv',
            'file_type' => 'csv',
            'stored_path' => 'tests/receipt-'.$order->id.'.csv',
            'content_hash' => hash('sha256', 'receipt-'.$order->id.Str::uuid()),
            'format_id' => 'ROYAL_EXPRESS_INVOICE_V1',
            'entered_order_count' => 1,
            'entered_total_collected_cod' => 250,
            'entered_delivery_charge' => 0,
            'entered_net_income' => 250,
            'file_row_count' => 1,
            'matched_count' => 1,
            'status' => CourierReceiptImportStatus::CONFIRMED->value,
            'confirmed_at' => $confirmedAtUtc,
            'confirmed_by' => $supplier->id,
        ]);

        CourierReceiptImportRow::query()->create([
            'courier_receipt_import_id' => $import->id,
            'row_number' => 1,
            'raw_tracking_number' => $tracking,
            'normalized_tracking_number' => $tracking,
            'match_result' => CourierReceiptImportRowMatchResult::MATCHED->value,
            'matched_order_id' => $order->id,
            'matched_shipment_id' => $shipment->id,
        ]);

        return $order;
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
        $countryId = $this->countryByIso('LK')->id;

        return Order::query()->create(array_merge([
            'uuid' => (string) Str::uuid(),
            'order_number' => 'ORD-'.Str::upper(Str::random(8)),
            'source' => 'MANUAL',
            'status' => OrderStatus::PENDING->value,
            'market_id' => $market->id,
            'currency_id' => $market->currency_id,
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
