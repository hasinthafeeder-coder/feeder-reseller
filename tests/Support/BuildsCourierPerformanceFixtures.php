<?php

namespace Tests\Support;

use Carbon\CarbonImmutable;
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
use Feeder\Core\Models\Market;
use Feeder\Core\Models\Order;
use Feeder\Core\Models\Permission;
use Feeder\Core\Models\Portal;
use Feeder\Core\Models\Role;
use Feeder\Core\Models\Shipment;
use Feeder\Core\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Builds orders with persisted final outcomes for courier performance tests.
 * Requires SetsUpMarketData.
 */
trait BuildsCourierPerformanceFixtures
{
    private ?User $courierFixtureSupplier = null;

    /**
     * @param  list<string>  $permissionSlugs
     * @param  list<string>  $marketCodes
     */
    protected function makeCourierFixtureReseller(array $permissionSlugs, array $marketCodes = ['lk']): User
    {
        $portal = $this->courierFixturePortal(PortalCode::RESELLER);

        $company = Company::query()->create([
            'uuid' => (string) Str::uuid(),
            'portal_id' => $portal->id,
            'name' => 'Courier Perf Reseller '.Str::lower(Str::random(5)),
            'email' => 'cp-reseller-'.Str::uuid().'@feeder.local',
            'phone' => '077'.random_int(100000, 999999),
            'registration_number' => 'REG-'.Str::random(6),
            'status' => CompanyStatus::ACTIVE->value,
        ]);

        $user = User::query()->create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'email' => 'cp-owner-'.Str::uuid().'@feeder.local',
            'phone' => '077'.random_int(1000000, 9999999),
            'password' => Hash::make('password'),
            'user_type' => UserType::OWNER->value,
            'status' => UserStatus::ACTIVE->value,
            'phone_verified_at' => now(),
        ]);

        $company->forceFill(['owner_user_id' => $user->id])->save();
        $this->configureResellerCompany($company, $marketCodes);

        if ($permissionSlugs !== []) {
            $role = Role::query()->create([
                'uuid' => (string) Str::uuid(),
                'portal_id' => $portal->id,
                'company_id' => $company->id,
                'slug' => 'cp-role-'.Str::lower(Str::random(8)),
                'name' => 'Courier Perf Role',
                'description' => 'Test',
                'is_system' => false,
            ]);

            foreach ($permissionSlugs as $slug) {
                $permission = Permission::query()->firstOrCreate(
                    ['portal_id' => $portal->id, 'slug' => $slug],
                    [
                        'uuid' => (string) Str::uuid(),
                        'module' => 'Dashboard',
                        'group' => 'Dashboard',
                        'name' => $slug,
                        'sort_order' => 1,
                    ]
                );
                $role->permissions()->syncWithoutDetaching([$permission->id]);
                $user->directPermissions()->syncWithoutDetaching([$permission->id => ['allowed' => true]]);
            }

            $user->forceFill(['role_id' => $role->id])->save();
        }

        return $user->fresh(['company']);
    }

    /**
     * @return array{courier: Courier, service: CourierService, city: CourierCity}
     */
    protected function makeCourierFixture(string $name, string $district = 'Colombo', string $city = 'Colombo 03'): array
    {
        $courier = Courier::query()->create([
            'code' => 'CP'.strtoupper(Str::random(6)),
            'name' => $name,
            'is_active' => true,
        ]);

        $service = CourierService::query()->create([
            'courier_id' => $courier->id,
            'code' => 'STD',
            'name' => 'Standard',
            'external_service_id' => 'ext-'.Str::lower(Str::random(8)),
            'is_active' => true,
        ]);

        return [
            'courier' => $courier,
            'service' => $service,
            'city' => $this->makeCourierCityFixture($courier, $district, $city),
        ];
    }

    protected function makeCourierCityFixture(Courier $courier, string $district, string $city): CourierCity
    {
        return CourierCity::query()->create([
            'courier_id' => $courier->id,
            'district_name' => $district,
            'city_name' => $city,
            'external_city_code' => 'C'.Str::upper(Str::random(8)),
            'external_district_code' => 'D'.Str::upper(Str::random(4)),
            'is_active' => true,
        ]);
    }

    /**
     * Creates an order in the given status with its outcome timestamp, and a
     * shipment when a courier setup is given.
     *
     * @param  array{courier: Courier, service: CourierService, city: CourierCity}|null  $courierSetup
     * @param  array<string, mixed>  $overrides
     */
    protected function makeOutcomeOrder(
        User $reseller,
        Market $market,
        ?array $courierSetup,
        OrderStatus $status,
        array $overrides = [],
        ?CourierCity $city = null,
        ?CarbonImmutable $outcomeAt = null,
    ): Order {
        $outcomeAt ??= CarbonImmutable::now()->subDays(5);
        $outcomeColumns = match ($status) {
            OrderStatus::DELIVERED => ['delivered_at' => $outcomeAt],
            OrderStatus::RETURNED => ['returned_at' => $outcomeAt],
            default => [],
        };

        $supplier = $this->courierFixtureSupplier();
        $countryId = $this->countryByIso('LK')->id;

        $order = Order::query()->create(array_merge([
            'uuid' => (string) Str::uuid(),
            'order_number' => 'CP-'.Str::upper(Str::random(10)),
            'source' => 'MANUAL',
            'status' => $status->value,
            'market_id' => $market->id,
            'currency_id' => $market->currency_id,
            'market_code_snapshot' => strtoupper((string) $market->code),
            'currency_code_snapshot' => strtoupper((string) ($market->currency?->iso_code ?? 'LKR')),
            'reseller_id' => $reseller->id,
            'reseller_company_id' => $reseller->company_id,
            'supplier_id' => $supplier->id,
            'customer_id' => $this->courierFixtureCustomer($countryId)->id,
            'available_in_pool' => false,
            'customer_name_snapshot' => 'Customer',
            'primary_phone_snapshot' => '070'.random_int(1000000, 9999999),
            'primary_phone_country_id' => $countryId,
            'items_subtotal' => 250,
            'customer_payable_amount' => 250,
            'created_by' => $reseller->id,
        ], $outcomeColumns, $overrides));

        if ($courierSetup !== null) {
            Shipment::query()->create([
                'uuid' => (string) Str::uuid(),
                'order_id' => $order->id,
                'supplier_id' => $supplier->id,
                'courier_id' => $courierSetup['courier']->id,
                'courier_service_id' => $courierSetup['service']->id,
                'courier_city_id' => ($city ?? $courierSetup['city'])->id,
                'tracking_number' => 'CPTRK'.$order->id,
                'currency_id' => $market->currency_id,
                'status' => ShipmentStatus::BOOKED->value,
            ]);
        }

        return $order;
    }

    /**
     * @param  array{courier: Courier, service: CourierService, city: CourierCity}  $courierSetup
     */
    protected function makeOutcomeOrders(int $count, User $reseller, Market $market, array $courierSetup, OrderStatus $status, array $overrides = []): void
    {
        for ($i = 0; $i < $count; $i++) {
            $this->makeOutcomeOrder($reseller, $market, $courierSetup, $status, $overrides);
        }
    }

    private function courierFixtureSupplier(): User
    {
        if ($this->courierFixtureSupplier !== null) {
            return $this->courierFixtureSupplier;
        }

        $portal = $this->courierFixturePortal(PortalCode::SUPPLIER);

        $company = Company::query()->create([
            'uuid' => (string) Str::uuid(),
            'portal_id' => $portal->id,
            'name' => 'Courier Perf Supplier '.Str::lower(Str::random(5)),
            'email' => 'cp-supplier-'.Str::uuid().'@feeder.local',
            'phone' => '075'.random_int(100000, 999999),
            'status' => CompanyStatus::ACTIVE->value,
            'operation_market_id' => $this->marketByCode('lk')->id,
        ]);

        $user = User::query()->create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'email' => 'cp-supplier-user-'.Str::uuid().'@feeder.local',
            'phone' => '075'.random_int(1000000, 9999999),
            'password' => Hash::make('password'),
            'user_type' => UserType::OWNER->value,
            'status' => UserStatus::ACTIVE->value,
            'phone_verified_at' => now(),
        ]);

        $company->forceFill(['owner_user_id' => $user->id])->save();

        return $this->courierFixtureSupplier = $user;
    }

    private function courierFixtureCustomer(int $countryId): Customer
    {
        return Customer::query()->create([
            'uuid' => (string) Str::uuid(),
            'display_name' => 'Customer '.Str::random(4),
            'primary_country_id' => $countryId,
            'is_banned' => false,
        ]);
    }

    private function courierFixturePortal(PortalCode $code): Portal
    {
        return Portal::query()->firstOrCreate(
            ['code' => $code->value],
            [
                'uuid' => (string) Str::uuid(),
                'name' => $code->value.' Portal',
                'subdomain' => strtolower($code->value).'-'.Str::lower(Str::random(4)),
                'description' => $code->value.' Portal',
                'is_active' => true,
            ]
        );
    }
}
