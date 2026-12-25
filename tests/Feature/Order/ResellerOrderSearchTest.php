<?php

namespace Tests\Feature\Order;

use Feeder\Core\Authorization\Services\MenuService;
use Feeder\Core\Enums\CompanyStatus;
use Feeder\Core\Enums\OrderStatus;
use Feeder\Core\Enums\PortalCode;
use Feeder\Core\Enums\ShipmentStatus;
use Feeder\Core\Enums\UserStatus;
use Feeder\Core\Enums\UserType;
use Feeder\Core\Models\Company;
use Feeder\Core\Models\Courier;
use Feeder\Core\Models\CourierCity;
use Feeder\Core\Models\CourierService;
use Feeder\Core\Models\Customer;
use Feeder\Core\Models\CustomerPhone;
use Feeder\Core\Models\Order;
use Feeder\Core\Models\Permission;
use Feeder\Core\Models\Portal;
use Feeder\Core\Models\Role;
use Feeder\Core\Models\Shipment;
use Feeder\Core\Models\User;
use Feeder\Core\Models\UserProfile;
use Feeder\Core\Services\Order\CallCenterAgentEligibilityService;
use Feeder\Core\Services\UuidService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Support\SetsUpMarketData;
use Tests\Support\UsesMysqlTestDatabase;
use Tests\TestCase;

class ResellerOrderSearchTest extends TestCase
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

    public function test_reseller_opens_search_page_with_prompt_and_navigation_entry(): void
    {
        $reseller = $this->makeResellerWithPermission(['orders.view']);

        $this->actingAs($reseller)
            ->get(route('orders.search'))
            ->assertOk()
            ->assertSee('id="resellerOrderSearchPage"', false)
            ->assertSee('id="orderSearchPrompt"', false)
            ->assertSee('href="'.route('orders.search').'"', false)
            ->assertSee('Order Search')
            ->assertDontSee('id="orderSearchTable"', false);
    }

    public function test_search_covers_orders_in_every_status(): void
    {
        $reseller = $this->makeResellerWithPermission(['orders.view']);
        $supplier = $this->makeSupplierUser();

        $statuses = [
            OrderStatus::PENDING,
            OrderStatus::FIRST_ATTEMPT,
            OrderStatus::CONFIRMED,
            OrderStatus::DISPATCHED,
            OrderStatus::DELIVERED,
            OrderStatus::RETURNED,
            OrderStatus::CANCELLED,
        ];

        foreach ($statuses as $index => $status) {
            $this->makeOrder($reseller, $supplier, [
                'order_number' => '1269900'.$index,
                'status' => $status->value,
                'customer_name_snapshot' => 'Statuscheck Person '.$index,
            ]);
        }

        $response = $this->actingAs($reseller)
            ->get(route('orders.search', ['q' => 'Statuscheck']))
            ->assertOk()
            ->assertSee('id="orderSearchTable"', false);

        foreach ($statuses as $index => $status) {
            $response->assertSee('1269900'.$index)
                ->assertSee($status->label());
        }
    }

    public function test_search_by_order_number_prefix(): void
    {
        $reseller = $this->makeResellerWithPermission(['orders.view']);
        $supplier = $this->makeSupplierUser();

        $this->makeOrder($reseller, $supplier, ['order_number' => '1260015555', 'customer_name_snapshot' => 'Alpha Buyer']);
        $this->makeOrder($reseller, $supplier, ['order_number' => '1269990000', 'customer_name_snapshot' => 'Beta Buyer']);

        $this->actingAs($reseller)
            ->get(route('orders.search', ['q' => '12600155']))
            ->assertOk()
            ->assertSee('1260015555')
            ->assertDontSee('1269990000');
    }

    public function test_search_by_customer_name_substring(): void
    {
        $reseller = $this->makeResellerWithPermission(['orders.view']);
        $supplier = $this->makeSupplierUser();

        $this->makeOrder($reseller, $supplier, ['order_number' => '1261000001', 'customer_name_snapshot' => 'Nimal Perera']);
        $this->makeOrder($reseller, $supplier, ['order_number' => '1261000002', 'customer_name_snapshot' => 'Kamala Silva']);

        $this->actingAs($reseller)
            ->get(route('orders.search', ['q' => 'perer']))
            ->assertOk()
            ->assertSee('1261000001')
            ->assertSee('Nimal Perera')
            ->assertDontSee('1261000002');
    }

    public function test_search_by_contact_number_uses_normalized_customer_phone(): void
    {
        $reseller = $this->makeResellerWithPermission(['orders.view']);
        $supplier = $this->makeSupplierUser();
        $countryId = $this->countryByIso('LK')->id;

        $customer = $this->makeCustomer();
        CustomerPhone::query()->create([
            'customer_id' => $customer->id,
            'country_id' => $countryId,
            'normalized_phone' => '0771234567',
            'raw_phone' => '077 123 4567',
            'is_primary' => true,
        ]);

        $this->makeOrder($reseller, $supplier, [
            'order_number' => '1262000001',
            'customer_id' => $customer->id,
            'primary_phone_snapshot' => '077-123-4567',
        ]);
        $this->makeOrder($reseller, $supplier, [
            'order_number' => '1262000002',
            'secondary_phone_snapshot' => '0719998888',
        ]);
        $this->makeOrder($reseller, $supplier, ['order_number' => '1262000003']);

        // International format resolves through the LK normalizer to the stored 0771234567.
        $this->actingAs($reseller)
            ->get(route('orders.search', ['q' => '+94 77 123 4567']))
            ->assertOk()
            ->assertSee('1262000001')
            ->assertDontSee('1262000002')
            ->assertDontSee('1262000003');

        // Snapshot match on the secondary contact number.
        $this->actingAs($reseller)
            ->get(route('orders.search', ['q' => '0719998888']))
            ->assertOk()
            ->assertSee('1262000002')
            ->assertDontSee('1262000001');
    }

    public function test_search_by_shipment_tracking_number(): void
    {
        $reseller = $this->makeResellerWithPermission(['orders.view']);
        $supplier = $this->makeSupplierUser();
        $courier = $this->makeCourier('Search Courier');

        $shipped = $this->makeOrder($reseller, $supplier, [
            'order_number' => '1263000001',
            'status' => OrderStatus::DISPATCHED->value,
        ]);
        $this->makeShipment($shipped, $courier, 'TRKSEARCH7788');
        $this->makeOrder($reseller, $supplier, ['order_number' => '1263000002']);

        $this->actingAs($reseller)
            ->get(route('orders.search', ['q' => 'TRKSEARCH7788']))
            ->assertOk()
            ->assertSee('1263000001')
            ->assertSee('TRKSEARCH7788')
            ->assertSee('Search Courier')
            ->assertDontSee('1263000002');
    }

    public function test_no_matches_shows_empty_state(): void
    {
        $reseller = $this->makeResellerWithPermission(['orders.view']);
        $supplier = $this->makeSupplierUser();
        $this->makeOrder($reseller, $supplier, ['order_number' => '1264000001']);

        $this->actingAs($reseller)
            ->get(route('orders.search', ['q' => 'Nobody Matches This']))
            ->assertOk()
            ->assertSee('id="orderSearchEmpty"', false)
            ->assertSee('No matching orders')
            ->assertDontSee('id="orderSearchTable"', false);
    }

    public function test_like_wildcards_in_input_are_treated_literally(): void
    {
        $reseller = $this->makeResellerWithPermission(['orders.view']);
        $supplier = $this->makeSupplierUser();
        $this->makeOrder($reseller, $supplier, ['order_number' => '1264500001', 'customer_name_snapshot' => 'Wild Card']);

        $this->actingAs($reseller)
            ->get(route('orders.search', ['q' => '%%%']))
            ->assertOk()
            ->assertSee('id="orderSearchEmpty"', false)
            ->assertDontSee('1264500001');

        $this->actingAs($reseller)
            ->get(route('orders.search', ['q' => '___']))
            ->assertOk()
            ->assertSee('id="orderSearchEmpty"', false)
            ->assertDontSee('1264500001');
    }

    public function test_pagination_preserves_search_query(): void
    {
        $reseller = $this->makeResellerWithPermission(['orders.view']);
        $supplier = $this->makeSupplierUser();

        for ($i = 1; $i <= 26; $i++) {
            $this->makeOrder($reseller, $supplier, [
                'order_number' => sprintf('12650%05d', $i),
                'customer_name_snapshot' => 'Paginated Person',
            ]);
        }
        $this->makeOrder($reseller, $supplier, ['order_number' => '1265999999', 'customer_name_snapshot' => 'Other Person']);

        $this->actingAs($reseller)
            ->get(route('orders.search', ['q' => 'Paginated']))
            ->assertOk()
            ->assertSee('of 26 order(s)', false)
            ->assertSee('id="orderSearchPagination"', false)
            ->assertSee('q=Paginated&amp;page=2', false);

        // Latest first: page 2 holds the oldest matching order only.
        $this->actingAs($reseller)
            ->get(route('orders.search', ['q' => 'Paginated', 'page' => 2]))
            ->assertOk()
            ->assertSee('1265000001')
            ->assertDontSee('1265000026')
            ->assertDontSee('1265999999')
            ->assertSee('q=Paginated&amp;page=1', false);
    }

    public function test_results_and_counts_never_include_other_company_orders(): void
    {
        $resellerA = $this->makeResellerWithPermission(['orders.view']);
        $resellerB = $this->makeResellerWithPermission(['orders.view']);
        $supplier = $this->makeSupplierUser();
        $courier = $this->makeCourier('Shared Courier');
        $countryId = $this->countryByIso('LK')->id;

        $sharedCustomer = $this->makeCustomer();
        CustomerPhone::query()->create([
            'customer_id' => $sharedCustomer->id,
            'country_id' => $countryId,
            'normalized_phone' => '0775550000',
            'raw_phone' => '0775550000',
            'is_primary' => true,
        ]);

        $own = $this->makeOrder($resellerA, $supplier, [
            'order_number' => '1266000001',
            'customer_id' => $sharedCustomer->id,
            'customer_name_snapshot' => 'Isolation Shopper',
            'primary_phone_snapshot' => '0775550000',
        ]);
        $this->makeShipment($own, $courier, 'ISOTRK0001');

        $foreign = $this->makeOrder($resellerB, $supplier, [
            'order_number' => '1266000002',
            'customer_id' => $sharedCustomer->id,
            'customer_name_snapshot' => 'Isolation Shopper',
            'primary_phone_snapshot' => '0775550000',
        ]);
        $this->makeShipment($foreign, $courier, 'ISOTRK0002');

        foreach (['Isolation', '0775550000', '1266000', 'ISOTRK000'] as $term) {
            $this->actingAs($resellerA)
                ->get(route('orders.search', ['q' => $term]))
                ->assertOk()
                ->assertSee('1266000001')
                ->assertDontSee('1266000002')
                ->assertDontSee('ISOTRK0002')
                ->assertDontSee($foreign->uuid)
                ->assertSee('of 1 order(s)', false);
        }

        $this->actingAs($resellerA)
            ->get(route('orders.search', ['q' => 'ISOTRK0002']))
            ->assertOk()
            ->assertSee('id="orderSearchEmpty"', false);

        // A forged company_id parameter does not change the search scope.
        $this->actingAs($resellerA)
            ->get(route('orders.search', ['q' => '1266000002', 'company_id' => $resellerB->company_id]))
            ->assertOk()
            ->assertSee('id="orderSearchEmpty"', false);
    }

    public function test_cca_can_search_all_orders_in_own_company_only(): void
    {
        $owner = $this->makeResellerWithPermission(['orders.view']);
        $otherOwner = $this->makeResellerWithPermission(['orders.view']);
        $supplier = $this->makeSupplierUser();
        $cca = $this->makeCca($owner->company, ['orders.view']);
        $otherCca = $this->makeCca($owner->company, ['orders.view']);

        $this->makeOrder($owner, $supplier, [
            'order_number' => '1267000001',
            'customer_name_snapshot' => 'Ccasearch Mine',
            'cca_id' => $cca->id,
        ]);
        $this->makeOrder($owner, $supplier, [
            'order_number' => '1267000002',
            'customer_name_snapshot' => 'Ccasearch Colleague',
            'cca_id' => $otherCca->id,
            'status' => OrderStatus::DELIVERED->value,
        ]);
        $this->makeOrder($owner, $supplier, [
            'order_number' => '1267000003',
            'customer_name_snapshot' => 'Ccasearch Unassigned',
            'status' => OrderStatus::DISPATCHED->value,
        ]);
        $this->makeOrder($otherOwner, $supplier, [
            'order_number' => '1267000004',
            'customer_name_snapshot' => 'Ccasearch Foreign',
        ]);

        $this->actingAs($cca)
            ->get(route('orders.search', ['q' => 'Ccasearch']))
            ->assertOk()
            ->assertSee('href="'.route('orders.search').'"', false)
            ->assertSee('1267000001')
            ->assertSee('1267000002')
            ->assertSee('1267000003')
            ->assertDontSee('1267000004')
            ->assertSee('of 3 order(s)', false);
    }

    public function test_search_does_not_let_cca_operate_on_orders_assigned_to_another_cca(): void
    {
        $owner = $this->makeResellerWithPermission(['orders.view']);
        $supplier = $this->makeSupplierUser();
        $cca = $this->makeCca($owner->company, ['orders.view', 'orders.status.update', 'orders.comments.create']);
        $otherCca = $this->makeCca($owner->company, ['orders.view']);

        $order = $this->makeOrder($owner, $supplier, [
            'order_number' => '1268000001',
            'customer_name_snapshot' => 'Restricted Order',
            'cca_id' => $otherCca->id,
            'status' => OrderStatus::PENDING->value,
        ]);

        $this->actingAs($cca)
            ->get(route('orders.search', ['q' => '1268000001']))
            ->assertOk()
            ->assertSee('1268000001')
            ->assertSee(route('orders.show', $order), false);

        $this->actingAs($cca)
            ->from(route('orders.show', $order))
            ->post(route('orders.status.update', $order), [
                'status' => OrderStatus::FIRST_ATTEMPT->value,
            ])
            ->assertRedirect(route('orders.show', $order))
            ->assertSessionHasErrors('order');

        $this->assertSame(OrderStatus::PENDING, $order->fresh()->status);
        $this->assertSame((int) $otherCca->id, (int) $order->fresh()->cca_id);
    }

    public function test_users_without_order_view_permission_cannot_access_search(): void
    {
        $reseller = $this->makeResellerWithPermission(['products.view']);
        $supplier = $this->makeSupplierUser();
        $this->makeOrder($reseller, $supplier, ['order_number' => '1269100001']);

        $this->actingAs($reseller)
            ->get(route('orders.search'))
            ->assertForbidden();

        $this->actingAs($reseller)
            ->get(route('orders.search', ['q' => '1269100001']))
            ->assertForbidden();
    }

    public function test_guests_are_redirected_away_from_search(): void
    {
        $this->get(route('orders.search', ['q' => '1269100001']))
            ->assertRedirect();
    }

    public function test_menu_exposes_search_only_to_users_with_order_view_permission(): void
    {
        $owner = $this->makeResellerWithPermission(['orders.view']);
        $cca = $this->makeCca($owner->company, ['orders.view']);
        $unauthorized = $this->makeResellerWithPermission(['products.view']);

        $this->assertContains('orders.search', $this->resellerMenuRoutes($owner));
        $this->assertContains('orders.search', $this->resellerMenuRoutes($cca));
        $this->assertNotContains('orders.search', $this->resellerMenuRoutes($unauthorized));
    }

    public function test_invalid_or_oversized_input_is_rejected_safely(): void
    {
        $reseller = $this->makeResellerWithPermission(['orders.view']);

        $this->actingAs($reseller)
            ->get(route('orders.search', ['q' => 'ab']))
            ->assertRedirect(route('orders.search'))
            ->assertSessionHasErrors('q');

        $this->actingAs($reseller)
            ->get(route('orders.search', ['q' => str_repeat('a', 101)]))
            ->assertRedirect(route('orders.search'))
            ->assertSessionHasErrors('q');

        $this->actingAs($reseller)
            ->get(route('orders.search').'?q[]=1260000001')
            ->assertRedirect(route('orders.search'))
            ->assertSessionHasErrors('q');

        $this->actingAs($reseller)
            ->getJson(route('orders.search', ['q' => str_repeat('a', 101)]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('q');

        $this->actingAs($reseller)
            ->followingRedirects()
            ->get(route('orders.search', ['q' => 'ab']))
            ->assertOk()
            ->assertSee('id="orderSearchError"', false)
            ->assertSee('Enter at least 3 characters to search.')
            ->assertDontSee('id="orderSearchTable"', false);
    }

    /**
     * @return list<string>
     */
    private function resellerMenuRoutes(User $user): array
    {
        $routes = [];
        $collect = function (array $items) use (&$collect, &$routes): void {
            foreach ($items as $item) {
                if ($item->getRoute() !== null) {
                    $routes[] = $item->getRoute();
                }
                $collect($item->getChildren());
            }
        };

        foreach (app(MenuService::class)->getResellerMenu($user->fresh())->getSections() as $section) {
            $collect($section->getItems());
        }

        return $routes;
    }

    /**
     * @param  list<string>  $permissionSlugs
     */
    private function makeResellerWithPermission(array $permissionSlugs): User
    {
        $portal = $this->resellerPortal();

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
    private function makeCca(Company $company, array $permissionSlugs): User
    {
        $portal = $this->resellerPortal();
        $role = Role::query()->firstOrCreate(
            [
                'portal_id' => $portal->id,
                'slug' => CallCenterAgentEligibilityService::ROLE_SLUG,
            ],
            [
                'uuid' => UuidService::generate(),
                'company_id' => null,
                'name' => 'Call Center Agent',
                'description' => 'CCA',
                'is_system' => true,
            ]
        );

        $cca = User::query()->create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'role_id' => $role->id,
            'email' => 'cca-'.Str::uuid().'@feeder.local',
            'phone' => '076'.random_int(1000000, 9999999),
            'password' => Hash::make('password'),
            'user_type' => UserType::EMPLOYEE->value,
            'status' => UserStatus::ACTIVE->value,
            'phone_verified_at' => now(),
        ]);

        UserProfile::query()->create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $cca->id,
            'first_name' => 'Test',
            'last_name' => 'Agent',
        ]);

        $this->attachPermissions($cca, $portal, $permissionSlugs);

        return $cca->fresh(['role.portal', 'profile', 'company']);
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
                    'module' => 'Orders',
                    'group' => 'Orders',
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

    private function resellerPortal(): Portal
    {
        return Portal::query()->firstOrCreate(
            ['code' => PortalCode::RESELLER->value],
            [
                'uuid' => (string) Str::uuid(),
                'name' => 'Reseller Portal',
                'subdomain' => 'reseller-'.Str::lower(Str::random(4)),
                'description' => 'Reseller Portal',
                'is_active' => true,
            ]
        );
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

    private function makeCustomer(): Customer
    {
        return Customer::query()->create([
            'uuid' => (string) Str::uuid(),
            'display_name' => 'Customer '.Str::random(4),
            'primary_country_id' => $this->countryByIso('LK')->id,
            'is_banned' => false,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeOrder(User $reseller, User $supplier, array $overrides = []): Order
    {
        $market = $this->marketByCode('lk');
        $countryId = $this->countryByIso('LK')->id;

        return Order::query()->create(array_merge([
            'uuid' => (string) Str::uuid(),
            'order_number' => '12'.random_int(10000000, 99999999),
            'source' => 'MANUAL',
            'status' => OrderStatus::PENDING->value,
            'market_id' => $market->id,
            'currency_id' => $market->currency_id,
            'market_code_snapshot' => 'LK',
            'currency_code_snapshot' => 'LKR',
            'reseller_id' => $reseller->id,
            'reseller_company_id' => $reseller->company_id,
            'supplier_id' => $supplier->id,
            'customer_id' => $overrides['customer_id'] ?? $this->makeCustomer()->id,
            'customer_name_snapshot' => 'Default Shopper',
            'primary_phone_snapshot' => '070'.random_int(1000000, 9999999),
            'primary_phone_country_id' => $countryId,
            'items_subtotal' => 250,
            'customer_payable_amount' => 250,
            'created_by' => $reseller->id,
        ], $overrides));
    }

    private function makeCourier(string $name): Courier
    {
        return Courier::query()->create([
            'uuid' => (string) Str::uuid(),
            'code' => Str::lower(Str::random(8)),
            'name' => $name,
            'is_active' => true,
        ]);
    }

    private function makeShipment(Order $order, Courier $courier, string $trackingNumber): Shipment
    {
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

        return Shipment::query()->create([
            'uuid' => (string) Str::uuid(),
            'order_id' => $order->id,
            'supplier_id' => $order->supplier_id,
            'courier_id' => $courier->id,
            'courier_service_id' => $service->id,
            'courier_city_id' => $city->id,
            'tracking_number' => $trackingNumber,
            'weight_snapshot' => 0.5,
            'courier_fee_snapshot' => 0,
            'currency_id' => $order->currency_id,
            'status' => ShipmentStatus::BOOKED,
            'booked_at' => now(),
        ]);
    }
}
