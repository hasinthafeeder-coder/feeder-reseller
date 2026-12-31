<?php

namespace Tests\Feature\Order;

use Feeder\Core\Enums\CompanyStatus;
use Feeder\Core\Enums\OrderSource;
use Feeder\Core\Enums\OrderStatus;
use Feeder\Core\Enums\OrderType;
use Feeder\Core\Enums\PortalCode;
use Feeder\Core\Enums\UserStatus;
use Feeder\Core\Enums\UserType;
use Feeder\Core\Models\Company;
use Feeder\Core\Models\Country;
use Feeder\Core\Models\Market;
use Feeder\Core\Models\Order;
use Feeder\Core\Models\Permission;
use Feeder\Core\Models\Portal;
use Feeder\Core\Models\Role;
use Feeder\Core\Models\User;
use Feeder\Core\Services\Order\CustomerIdentityService;
use Feeder\Core\Services\UuidService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Support\SetsUpMarketData;
use Tests\Support\UsesMysqlTestDatabase;
use Tests\TestCase;

class ResellerCustomerLookupScopeTest extends TestCase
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

    public function test_phone_lookup_returns_only_the_current_reseller_company_orders(): void
    {
        $resellerA = $this->makeResellerWithLookupPermission();
        $resellerB = $this->makeResellerWithLookupPermission();
        $supplier = $this->makeSupplierUser();
        $country = Country::query()->where('iso_code', 'LK')->firstOrFail();
        $phone = '077'.random_int(1000000, 9999999);

        $identity = app(CustomerIdentityService::class)->resolveOrCreate([
            'display_name' => 'Shared Customer',
            'primary_country_id' => $country->id,
            'primary_phone' => $phone,
            'primary_phone_country_id' => $country->id,
        ]);

        $ownOrder = $this->makeOrder($resellerA, $supplier, (int) $identity['customer']->id, 'OWN-'.$resellerA->id);
        $foreignOrder = $this->makeOrder($resellerB, $supplier, (int) $identity['customer']->id, 'FOR-'.$resellerB->id);

        $response = $this->actingAs($resellerA)
            ->getJson(route('orders.catalog.customer-lookup', [
                'phone' => $phone,
                'country_id' => $country->id,
            ]));

        $response->assertOk()
            ->assertJsonPath('data.found', true);

        $history = $response->json('data.order_history');
        $orderNumbers = array_column($history, 'order_number');

        $this->assertContains($ownOrder->order_number, $orderNumbers);
        $this->assertNotContains($foreignOrder->order_number, $orderNumbers);

        foreach ($history as $row) {
            $this->assertSame($resellerA->company->name, $row['reseller_company']);
        }
    }

    private function makeResellerWithLookupPermission(): User
    {
        $portal = Portal::query()->firstOrCreate(
            ['code' => PortalCode::RESELLER->value],
            [
                'uuid' => UuidService::generate(),
                'name' => 'Reseller Portal',
                'subdomain' => 'reseller-'.Str::lower(Str::random(4)),
                'description' => 'Reseller Portal',
                'is_active' => true,
            ]
        );

        $company = Company::query()->create([
            'uuid' => UuidService::generate(),
            'portal_id' => $portal->id,
            'name' => 'Lookup Co '.Str::lower(Str::random(4)),
            'email' => 'lookup-'.Str::uuid().'@feeder.local',
            'phone' => '077'.random_int(1000000, 9999999),
            'status' => CompanyStatus::ACTIVE->value,
        ]);

        $role = Role::query()->create([
            'uuid' => UuidService::generate(),
            'portal_id' => $portal->id,
            'company_id' => null,
            'slug' => 'lookup-'.Str::lower(Str::random(6)),
            'name' => 'Lookup',
            'description' => 'Lookup',
            'is_system' => false,
        ]);

        $permission = Permission::query()->firstOrCreate(
            [
                'portal_id' => $portal->id,
                'slug' => 'orders.create',
            ],
            [
                'uuid' => UuidService::generate(),
                'module' => 'Orders',
                'group' => 'Orders',
                'name' => 'orders.create',
                'description' => null,
                'sort_order' => 10,
            ]
        );
        $role->permissions()->sync([$permission->id]);

        $user = User::query()->create([
            'uuid' => UuidService::generate(),
            'company_id' => $company->id,
            'email' => $company->email,
            'phone' => $company->phone,
            'password' => Hash::make('password'),
            'user_type' => UserType::OWNER->value,
            'status' => UserStatus::ACTIVE->value,
            'role_id' => $role->id,
            'phone_verified_at' => now(),
        ]);

        $company->forceFill(['owner_user_id' => $user->id])->save();

        return $user->fresh(['company', 'role']);
    }

    private function makeSupplierUser(): User
    {
        $portal = Portal::query()->firstOrCreate(
            ['code' => PortalCode::SUPPLIER->value],
            [
                'uuid' => UuidService::generate(),
                'name' => 'Supplier Portal',
                'subdomain' => 'supplier-'.Str::lower(Str::random(4)),
                'description' => 'Supplier Portal',
                'is_active' => true,
            ]
        );

        $company = Company::query()->create([
            'uuid' => UuidService::generate(),
            'portal_id' => $portal->id,
            'name' => 'Supplier Co '.Str::lower(Str::random(4)),
            'email' => 'supplier-'.Str::uuid().'@feeder.local',
            'phone' => '077'.random_int(1000000, 9999999),
            'status' => CompanyStatus::ACTIVE->value,
        ]);

        $user = User::query()->create([
            'uuid' => UuidService::generate(),
            'company_id' => $company->id,
            'email' => $company->email,
            'phone' => $company->phone,
            'password' => Hash::make('password'),
            'user_type' => UserType::OWNER->value,
            'status' => UserStatus::ACTIVE->value,
            'phone_verified_at' => now(),
        ]);

        $company->forceFill(['owner_user_id' => $user->id])->save();

        return $user;
    }

    private function makeOrder(User $reseller, User $supplier, int $customerId, string $orderNumber): Order
    {
        $market = Market::query()->where('code', 'lk')->firstOrFail();

        return Order::query()->create([
            'uuid' => UuidService::generate(),
            'order_number' => $orderNumber,
            'source' => OrderSource::MANUAL->value,
            'order_type' => OrderType::NEW->value,
            'status' => OrderStatus::PENDING->value,
            'market_id' => $market->id,
            'currency_id' => $market->currency_id,
            'market_code_snapshot' => $market->code,
            'currency_code_snapshot' => 'LKR',
            'reseller_id' => $reseller->id,
            'reseller_company_id' => $reseller->company_id,
            'supplier_id' => $supplier->id,
            'customer_id' => $customerId,
            'customer_name_snapshot' => 'Shared Customer',
            'primary_phone_snapshot' => '0770000000',
            'primary_phone_country_id' => $market->country_id,
            'items_subtotal' => 1000,
            'customer_payable_amount' => 1000,
        ]);
    }
}
