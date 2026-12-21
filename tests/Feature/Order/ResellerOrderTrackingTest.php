<?php

namespace Tests\Feature\Order;

use Feeder\Core\Enums\CompanyStatus;
use Feeder\Core\Enums\OrderSource;
use Feeder\Core\Enums\OrderStatus;
use Feeder\Core\Enums\PortalCode;
use Feeder\Core\Enums\ShipmentStatus;
use Feeder\Core\Enums\UserStatus;
use Feeder\Core\Enums\UserType;
use Feeder\Core\Models\Company;
use Feeder\Core\Models\Country;
use Feeder\Core\Models\Courier;
use Feeder\Core\Models\CourierCity;
use Feeder\Core\Models\CourierService;
use Feeder\Core\Models\Customer;
use Feeder\Core\Models\Market;
use Feeder\Core\Models\Order;
use Feeder\Core\Models\Permission;
use Feeder\Core\Models\Portal;
use Feeder\Core\Models\Role;
use Feeder\Core\Models\Shipment;
use Feeder\Core\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Support\SetsUpMarketData;
use Tests\Support\UsesMysqlTestDatabase;
use Tests\TestCase;

class ResellerOrderTrackingTest extends TestCase
{
    use SetsUpMarketData;
    use UsesMysqlTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpMysqlTestDatabase();
        $this->seedMarketLookups();
        config([
            'cache.default' => 'array',
            'services.curfox.base_url' => 'https://v2-dashboards.api.curfox.com',
            'services.curfox.tenant' => 'royalexpress',
        ]);
    }

    protected function tearDown(): void
    {
        $this->tearDownMysqlTestDatabase();

        parent::tearDown();
    }

    public function test_ongoing_orders_exposes_track_order_only_for_eligible_dispatched_royal_orders_and_preserves_ticket_actions(): void
    {
        $reseller = $this->makeResellerWithPermissions([
            'orders.view',
            'courier_tickets.create',
            'courier_tickets.view',
        ]);
        $supplier = $this->makeSupplierUser();
        $royal = $this->makeCourier('ROYAL', 'Royal Express');
        $transExpress = $this->makeCourier('TRANSEXPRESS', 'TransExpress');
        $fardar = $this->makeCourier('FARDAR', 'Fardar Express');

        $eligibleOrder = $this->makeOrder($reseller, $supplier, $royal, OrderStatus::DISPATCHED, 'RA06157081');
        $eligibleTransExpressOrder = $this->makeOrder($reseller, $supplier, $transExpress, OrderStatus::DISPATCHED, 'STLBGsjdg8m00017');
        $packingOrder = $this->makeOrder($reseller, $supplier, $royal, OrderStatus::PACKING, 'RA06157082');
        $noWaybillOrder = $this->makeOrder($reseller, $supplier, $royal, OrderStatus::DISPATCHED, null);
        $unsupportedOrder = $this->makeOrder($reseller, $supplier, $fardar, OrderStatus::DISPATCHED, 'FD99999999');

        $response = $this->actingAs($reseller)
            ->get(route('orders.index'))
            ->assertOk()
            ->assertSee('id="ongoingOrderTrackingModal"', false);

        $orders = collect($response->viewData('workspaceOrders')['orders'] ?? []);

        $eligibleRow = $orders->firstWhere('order_number', $eligibleOrder->order_number);
        $this->assertNotNull($eligibleRow);
        $this->assertTrue((bool) $eligibleRow['can_track_order']);
        $this->assertSame(route('orders.tracking', ['order' => $eligibleOrder->uuid]), $eligibleRow['track_order_url']);
        $this->assertTrue((bool) $eligibleRow['can_create_ticket']);
        $this->assertSame(route('order-follow-ups.create', ['order' => $eligibleOrder->uuid]), $eligibleRow['create_ticket_url']);

        $eligibleTeRow = $orders->firstWhere('order_number', $eligibleTransExpressOrder->order_number);
        $this->assertNotNull($eligibleTeRow);
        $this->assertTrue((bool) $eligibleTeRow['can_track_order']);
        $this->assertSame(route('orders.tracking', ['order' => $eligibleTransExpressOrder->uuid]), $eligibleTeRow['track_order_url']);

        foreach ([$packingOrder, $noWaybillOrder, $unsupportedOrder] as $ineligible) {
            $row = $orders->firstWhere('order_number', $ineligible->order_number);
            $this->assertNotNull($row);
            $this->assertFalse((bool) $row['can_track_order']);
            $this->assertNull($row['track_order_url']);
        }
    }

    public function test_reseller_can_fetch_live_tracking_and_erp_status_is_unchanged(): void
    {
        Http::fake([
            'https://v2-dashboards.api.curfox.com/api/public/order/tracking-info' => Http::response([
                'data' => [
                    'timeline' => [
                        [
                            'status' => [
                                'name' => 'CONFIRMED',
                                'color' => '#1D4ED8',
                                'icon' => 'CheckSquareIcon',
                            ],
                            'date_time' => '2026-12-11T05:17:04.000000Z',
                            'date_time_ago' => '23 minutes ago',
                            'user' => [
                                'first_name' => 'Trend Lanka',
                                'last_name' => '-',
                            ],
                            'proofs' => [],
                        ],
                    ],
                    'order' => [
                        'waybill_number' => 'RA06157081',
                        'weight' => 1,
                        'cod' => 1790,
                        'customer_name' => 'Kumuduni Bandara',
                        'merchant' => 'Feeder.lk Dropshipping',
                    ],
                ],
            ], 200),
        ]);

        $reseller = $this->makeResellerWithPermissions(['orders.view']);
        $supplier = $this->makeSupplierUser();
        $royal = $this->makeCourier('ROYAL', 'Royal Express');
        $order = $this->makeOrder($reseller, $supplier, $royal, OrderStatus::DISPATCHED, 'RA06157081');

        $this->actingAs($reseller)
            ->getJson(route('orders.tracking', ['order' => $order->uuid]))
            ->assertOk()
            ->assertJsonPath('data.order.order_number', $order->order_number)
            ->assertJsonPath('data.order.erp_status', OrderStatus::DISPATCHED->value)
            ->assertJsonPath('data.tracking.tracking_number', 'RA06157081')
            ->assertJsonPath('data.tracking.courier_name', 'Royal Express')
            ->assertJsonPath('data.tracking.current_status', 'CONFIRMED')
            ->assertJsonPath('data.tracking.events.0.actor', 'Trend Lanka');

        $this->assertSame(OrderStatus::DISPATCHED, $order->fresh()->status);
    }

    public function test_reseller_cross_company_access_and_tampered_parameters_are_denied(): void
    {
        Http::fake();

        $resellerA = $this->makeResellerWithPermissions(['orders.view']);
        $resellerB = $this->makeResellerWithPermissions(['orders.view']);
        $supplier = $this->makeSupplierUser();
        $royal = $this->makeCourier('ROYAL', 'Royal Express');

        $companyBOrder = $this->makeOrder($resellerB, $supplier, $royal, OrderStatus::DISPATCHED, 'RA06157099');

        // Cross-company access must fail with 404 and never call provider API
        $this->actingAs($resellerA)
            ->getJson(route('orders.tracking', [
                'order' => $companyBOrder->uuid,
                'company_id' => $resellerB->company_id,
                'tracking_number' => 'RA06157099',
                'courier' => 'ROYAL',
            ]))
            ->assertNotFound();

        // Tampered non-existent order UUID
        $this->actingAs($resellerA)
            ->getJson(route('orders.tracking', ['order' => (string) Str::uuid()]))
            ->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_reseller_ineligible_orders_and_provider_failures_are_handled_safely(): void
    {
        $reseller = $this->makeResellerWithPermissions(['orders.view']);
        $supplier = $this->makeSupplierUser();
        $royal = $this->makeCourier('ROYAL', 'Royal Express');
        $fardar = $this->makeCourier('FARDAR', 'Fardar Express');

        $noWaybill = $this->makeOrder($reseller, $supplier, $royal, OrderStatus::DISPATCHED, null);
        $unsupported = $this->makeOrder($reseller, $supplier, $fardar, OrderStatus::DISPATCHED, 'FD001');
        $eligible = $this->makeOrder($reseller, $supplier, $royal, OrderStatus::DISPATCHED, 'RA002');

        Http::fake();

        $this->actingAs($reseller)
            ->getJson(route('orders.tracking', ['order' => $noWaybill->uuid, 'tracking_number' => 'RA002']))
            ->assertStatus(422);

        $this->actingAs($reseller)
            ->getJson(route('orders.tracking', ['order' => $unsupported->uuid, 'courier' => 'ROYAL']))
            ->assertStatus(422);

        Http::assertNothingSent();

        Http::fake(function (): void {
            throw new ConnectionException('cURL error 28: Operation timed out');
        });

        $this->actingAs($reseller)
            ->getJson(route('orders.tracking', ['order' => $eligible->uuid]))
            ->assertStatus(504)
            ->assertJsonPath('category', 'timeout')
            ->assertJsonPath('retryable', true);
    }

    public function test_reseller_can_fetch_live_transexpress_tracking_and_cross_company_is_denied(): void
    {
        Http::fake([
            'https://portal.transexpress.lk/api/tracking' => Http::response([
                'data' => [
                    'waybill_id' => 'STLBGsjdg8m00017',
                    'customer_name' => 'Secret Customer',
                    'customer_phone_no' => '0112555555',
                    'current_status' => 'In Transit',
                    'status_history' => [
                        [
                            'name' => 'In Transit',
                            'remarks' => 'Dispatched to hub',
                            'added_date' => '2026-12-11T06:00:00.000000Z',
                        ],
                    ],
                ],
            ], 200),
        ]);

        $resellerA = $this->makeResellerWithPermissions(['orders.view']);
        $resellerB = $this->makeResellerWithPermissions(['orders.view']);
        $supplier = $this->makeSupplierUser();
        $transExpress = $this->makeCourier('TRANSEXPRESS', 'TransExpress');

        $order = $this->makeOrder($resellerA, $supplier, $transExpress, OrderStatus::DISPATCHED, 'STLBGsjdg8m00017');

        $this->actingAs($resellerA)
            ->getJson(route('orders.tracking', ['order' => $order->uuid]))
            ->assertOk()
            ->assertJsonPath('data.order.erp_status', OrderStatus::DISPATCHED->value)
            ->assertJsonPath('data.tracking.tracking_number', 'STLBGsjdg8m00017')
            ->assertJsonPath('data.tracking.courier_code', 'TRANSEXPRESS')
            ->assertJsonPath('data.tracking.current_status', 'In Transit')
            ->assertJsonPath('data.tracking.events.0.remarks', 'Dispatched to hub');

        $this->actingAs($resellerB)
            ->getJson(route('orders.tracking', ['order' => $order->uuid]))
            ->assertNotFound();

        $this->assertSame(OrderStatus::DISPATCHED, $order->fresh()->status);
    }

    /**
     * @param  list<string>  $permissionSlugs
     */
    private function makeResellerWithPermissions(array $permissionSlugs): User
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
            'email' => 'reseller-'.Str::uuid().'@feeder.local',
            'phone' => '077'.random_int(1000000, 9999999),
            'password' => Hash::make('Password123!'),
            'user_type' => UserType::OWNER->value,
            'status' => UserStatus::ACTIVE->value,
            'company_id' => $company->id,
        ]);

        $role = Role::query()->create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Reseller Role '.Str::random(5),
            'slug' => 'reseller-role-'.Str::lower(Str::random(8)),
            'portal_id' => $portal->id,
            'is_system' => false,
        ]);

        foreach ($permissionSlugs as $slug) {
            $permission = Permission::query()->firstOrCreate(
                ['slug' => $slug],
                [
                    'uuid' => (string) Str::uuid(),
                    'name' => $slug,
                    'module' => explode('.', $slug)[0],
                ]
            );
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }

        $user->update(['role_id' => $role->id]);

        return $user->fresh();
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
            'phone' => '071'.random_int(100000, 999999),
            'registration_number' => 'SREG-'.Str::random(6),
            'status' => CompanyStatus::ACTIVE->value,
        ]);

        return User::query()->create([
            'uuid' => (string) Str::uuid(),
            'email' => 'supplier-'.Str::uuid().'@feeder.local',
            'phone' => '071'.random_int(1000000, 9999999),
            'password' => Hash::make('Password123!'),
            'user_type' => UserType::OWNER->value,
            'status' => UserStatus::ACTIVE->value,
            'company_id' => $company->id,
        ]);
    }

    private function makeCourier(string $code, string $name): Courier
    {
        return Courier::query()->updateOrCreate(
            ['code' => $code],
            [
                'uuid' => (string) Str::uuid(),
                'name' => $name,
                'is_active' => true,
            ]
        );
    }

    private function makeOrder(
        User $reseller,
        User $supplier,
        Courier $courier,
        OrderStatus $status,
        ?string $trackingNumber,
    ): Order {
        $service = CourierService::query()->firstOrCreate(
            [
                'courier_id' => $courier->id,
                'code' => 'STANDARD',
            ],
            [
                'uuid' => (string) Str::uuid(),
                'name' => 'Standard Delivery',
                'external_service_id' => strtolower($courier->code).'-std',
                'is_active' => true,
            ]
        );

        $city = CourierCity::query()->firstOrCreate(
            [
                'courier_id' => $courier->id,
                'city_name' => 'Colombo',
            ],
            [
                'uuid' => (string) Str::uuid(),
                'district_name' => 'Colombo',
                'name' => 'Colombo',
                'external_city_code' => 'COL-01',
                'is_active' => true,
            ]
        );

        $market = Market::query()->where('code', 'LK')->first() ?? Market::query()->firstOrFail();
        $countryId = $market->country_id ?? Country::query()->value('id');

        $customer = Customer::query()->create([
            'uuid' => (string) Str::uuid(),
            'display_name' => 'Kumuduni Bandara',
            'primary_country_id' => $countryId,
        ]);

        $order = Order::query()->create([
            'uuid' => (string) Str::uuid(),
            'order_number' => 'ORD-RES-'.random_int(100000, 999999),
            'source' => OrderSource::MANUAL,
            'status' => $status,
            'market_id' => $market->id,
            'currency_id' => $market->currency_id,
            'market_code_snapshot' => 'LK',
            'currency_code_snapshot' => 'LKR',
            'reseller_id' => $reseller->id,
            'reseller_company_id' => $reseller->company_id,
            'supplier_id' => $supplier->id,
            'customer_id' => $customer->id,
            'customer_name_snapshot' => 'Kumuduni Bandara',
            'primary_phone_snapshot' => '077'.random_int(1000000, 9999999),
            'primary_phone_country_id' => $countryId,
            'items_subtotal' => 1500,
            'courier_fee_amount' => 290,
            'customer_payable_amount' => 1790,
        ]);

        Shipment::query()->create([
            'uuid' => (string) Str::uuid(),
            'order_id' => $order->id,
            'supplier_id' => $supplier->id,
            'courier_id' => $courier->id,
            'courier_service_id' => $service->id,
            'courier_city_id' => $city->id,
            'tracking_number' => $trackingNumber,
            'weight_snapshot' => 1.0,
            'courier_fee_snapshot' => 290,
            'currency_id' => $market->currency_id,
            'status' => ShipmentStatus::BOOKED,
            'booked_at' => now(),
        ]);

        return $order->fresh(['shipment.courier', 'shipment.service']);
    }
}
