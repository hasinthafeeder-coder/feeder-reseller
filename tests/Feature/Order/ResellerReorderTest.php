<?php

namespace Tests\Feature\Order;

use App\Services\Order\ResellerManualOrderService;
use App\Services\Order\ResellerReorderService;
use Feeder\Core\Enums\CompanyStatus;
use Feeder\Core\Enums\OrderCommentContextType;
use Feeder\Core\Enums\OrderPaymentMethod;
use Feeder\Core\Enums\OrderPaymentReviewStatus;
use Feeder\Core\Enums\OrderSource;
use Feeder\Core\Enums\OrderStatus;
use Feeder\Core\Enums\OrderType;
use Feeder\Core\Enums\PortalCode;
use Feeder\Core\Enums\ProductStatus;
use Feeder\Core\Enums\ResellerReturnReason;
use Feeder\Core\Enums\ShipmentStatus;
use Feeder\Core\Enums\UserStatus;
use Feeder\Core\Enums\UserType;
use Feeder\Core\Models\Company;
use Feeder\Core\Models\Courier;
use Feeder\Core\Models\CourierCity;
use Feeder\Core\Models\CourierMarketPricing;
use Feeder\Core\Models\CourierService;
use Feeder\Core\Models\Order;
use Feeder\Core\Models\OrderComment;
use Feeder\Core\Models\OrderPaymentSubmission;
use Feeder\Core\Models\Permission;
use Feeder\Core\Models\Portal;
use Feeder\Core\Models\Product;
use Feeder\Core\Models\ProductCategory;
use Feeder\Core\Models\ProductVariant;
use Feeder\Core\Models\ResellerSupplierAssignment;
use Feeder\Core\Models\Role;
use Feeder\Core\Models\Shipment;
use Feeder\Core\Models\SupplierCourierAccount;
use Feeder\Core\Models\User;
use Feeder\Core\Services\Order\OrderCourierLookupService;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Cache\Repository as CacheRepositoryContract;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Support\SetsUpMarketData;
use Tests\Support\UsesMysqlTestDatabase;
use Tests\TestCase;

class ResellerReorderTest extends TestCase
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

    public function test_reordering_delivered_order_creates_new_pending_order_with_copied_details(): void
    {
        $reseller = $this->makeReseller(['orders.create', 'orders.view']);
        $supplier = $this->makeSupplierUser();
        $this->assignSupplier($reseller, $supplier);
        $variantA = $this->makeVariant($supplier, ['selling_price' => 250.00]);
        $variantB = $this->makeVariant($supplier, ['selling_price' => 400.00]);
        $courierSetup = $this->makeCourierSetup($supplier);

        $original = $this->makeCompletedOrder($reseller, OrderStatus::DELIVERED, [
            'supplier_id' => $supplier->id,
            'secondary_phone' => '071'.random_int(1000000, 9999999),
            'address_line2' => 'Near the temple',
            'postal_code' => '00300',
            'full_address_text' => '12 Test Street, Near the temple, Colombo 03',
            'items' => [
                ['product_variant_id' => $variantA->id, 'quantity' => 2],
                ['product_variant_id' => $variantB->id, 'quantity' => 3],
            ],
            'courier_id' => $courierSetup['courier']->id,
            'courier_service_id' => $courierSetup['service']->id,
            'courier_city_id' => $courierSetup['city']->id,
        ], $courierSetup);

        $response = $this->postReorder($reseller, $original)->assertOk()->assertJsonPath('success', true);

        $new = Order::query()->where('uuid', $response->json('data.uuid'))->firstOrFail();
        $new->load(['items', 'address']);
        $original->load(['items', 'address']);

        $this->assertNotSame((int) $original->id, (int) $new->id);
        $this->assertSame(OrderStatus::PENDING, $new->status);
        $this->assertSame(OrderType::REORDER, $new->order_type);
        $this->assertSame(OrderSource::MANUAL, $new->source);
        $this->assertNull($new->confirmed_at);
        $this->assertNull($new->shipment);
        $response->assertJsonPath('data.status', OrderStatus::PENDING->value);
        $response->assertJsonPath('data.source_order_number', $original->order_number);
        $response->assertJsonPath('data.replayed', false);

        $this->assertSame((int) $original->reseller_company_id, (int) $new->reseller_company_id);
        $this->assertSame((int) $original->supplier_id, (int) $new->supplier_id);
        $this->assertSame((int) $original->market_id, (int) $new->market_id);
        $this->assertSame((int) $original->customer_id, (int) $new->customer_id);
        $this->assertSame($original->customer_name_snapshot, $new->customer_name_snapshot);
        $this->assertSame($original->primary_phone_snapshot, $new->primary_phone_snapshot);
        $this->assertSame($original->secondary_phone_snapshot, $new->secondary_phone_snapshot);

        foreach (['recipient_name', 'line1', 'line2', 'city_name', 'district_name', 'postal_code', 'full_address_text', 'country_id'] as $field) {
            $this->assertEquals($original->address->{$field}, $new->address->{$field}, "Address field {$field} must be copied.");
        }

        $this->assertSame(
            $original->items->mapWithKeys(fn ($item) => [(int) $item->product_variant_id => (int) $item->quantity])->sortKeys()->all(),
            $new->items->mapWithKeys(fn ($item) => [(int) $item->product_variant_id => (int) $item->quantity])->sortKeys()->all(),
        );

        $this->assertSame((int) $courierSetup['courier']->id, (int) $new->draft_courier_id);
        $this->assertSame((int) $courierSetup['service']->id, (int) $new->draft_courier_service_id);
        $this->assertSame((int) $courierSetup['city']->id, (int) $new->draft_courier_city_id);
    }

    public function test_reordering_returned_order_works(): void
    {
        $reseller = $this->makeReseller(['orders.create', 'orders.view']);
        $supplier = $this->makeSupplierUser();
        $this->assignSupplier($reseller, $supplier);
        $variant = $this->makeVariant($supplier);

        $original = $this->makeCompletedOrder($reseller, OrderStatus::RETURNED, [
            'supplier_id' => $supplier->id,
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
        ]);

        $response = $this->postReorder($reseller, $original)->assertOk();

        $new = Order::query()->where('uuid', $response->json('data.uuid'))->firstOrFail();
        $this->assertSame(OrderStatus::PENDING, $new->status);
        $this->assertSame(OrderType::REORDER, $new->order_type);
        $this->assertSame(OrderSource::MANUAL, $new->source);
        $this->assertNull($new->returned_at);
        $this->assertSame(OrderStatus::RETURNED, $original->fresh()->status);
    }

    public function test_only_delivered_or_returned_orders_can_be_reordered(): void
    {
        $reseller = $this->makeReseller(['orders.create', 'orders.view']);
        $supplier = $this->makeSupplierUser();
        $this->assignSupplier($reseller, $supplier);
        $variant = $this->makeVariant($supplier);

        $pending = app(ResellerManualOrderService::class)->create($reseller, $this->orderInput([
            'supplier_id' => $supplier->id,
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
        ]));
        $this->assertSame(OrderType::NEW, $pending->order_type);
        $this->assertSame(OrderSource::MANUAL, $pending->source);

        $before = $this->companyOrderCount($reseller);

        $this->postReorder($reseller, $pending)
            ->assertStatus(422)
            ->assertJsonPath('message', 'Only delivered or returned orders can be re-ordered.');

        $this->assertSame($before, $this->companyOrderCount($reseller));
    }

    public function test_original_order_remains_unchanged(): void
    {
        $reseller = $this->makeReseller(['orders.create', 'orders.view']);
        $supplier = $this->makeSupplierUser();
        $this->assignSupplier($reseller, $supplier);
        $variant = $this->makeVariant($supplier);

        $original = $this->makeCompletedOrder($reseller, OrderStatus::DELIVERED, [
            'supplier_id' => $supplier->id,
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 2]],
        ]);

        $originalAttributes = $original->fresh()->getAttributes();
        $originalItems = $original->items()->orderBy('id')->get()->map->getAttributes()->all();
        $originalAddress = $original->address()->first()->getAttributes();
        $originalShipment = $original->shipment()->first()->getAttributes();
        $originalPayments = $original->paymentSubmissions()->get()->map->getAttributes()->all();
        $originalComments = OrderComment::query()->where('order_id', $original->id)->count();

        $this->postReorder($reseller, $original)->assertOk();

        $this->assertSame($originalAttributes, $original->fresh()->getAttributes());
        $this->assertSame($originalItems, $original->items()->orderBy('id')->get()->map->getAttributes()->all());
        $this->assertSame($originalAddress, $original->address()->first()->getAttributes());
        $this->assertSame($originalShipment, $original->shipment()->first()->getAttributes());
        $this->assertSame($originalPayments, $original->paymentSubmissions()->get()->map->getAttributes()->all());
        $this->assertSame($originalComments, OrderComment::query()->where('order_id', $original->id)->count());
    }

    public function test_discount_resets_and_prices_and_charges_are_recalculated(): void
    {
        $reseller = $this->makeReseller(['orders.create', 'orders.view']);
        $supplier = $this->makeSupplierUser();
        $this->assignSupplier($reseller, $supplier);
        $variant = $this->makeVariant($supplier, ['selling_price' => 250.00, 'company_commission' => 150.00]);
        $courierSetup = $this->makeCourierSetup($supplier);

        $original = $this->makeCompletedOrder($reseller, OrderStatus::DELIVERED, [
            'supplier_id' => $supplier->id,
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 2]],
            'discount_amount' => 50,
            'courier_id' => $courierSetup['courier']->id,
            'courier_service_id' => $courierSetup['service']->id,
            'courier_city_id' => $courierSetup['city']->id,
        ], $courierSetup);

        $this->assertSame('50.00', (string) $original->discount_amount);
        $this->assertSame('500.00', (string) $original->items_subtotal);
        $this->assertSame('300.00', (string) $original->company_commission_amount);

        // Current rules changed since the original order.
        $variant->forceFill(['selling_price' => 300.00, 'company_commission' => 175.00])->save();
        CourierMarketPricing::query()
            ->where('courier_id', $courierSetup['courier']->id)
            ->update(['first_kg_fee' => 700.00]);

        $response = $this->postReorder($reseller, $original)->assertOk();
        $new = Order::query()->where('uuid', $response->json('data.uuid'))->with('items')->firstOrFail();

        $expectedFee = (float) app(OrderCourierLookupService::class)->feePreviewForSupplierMarket(
            (int) $supplier->id,
            (int) $original->market_id,
            (int) $courierSetup['courier']->id,
            1.0,
            600.00,
            0.0,
        )['courier_fee_amount'];

        $this->assertSame('0.00', (string) $new->discount_amount);
        $this->assertSame('300.00', (string) $new->items->first()->unit_selling_price);
        $this->assertSame('600.00', (string) $new->items_subtotal);
        $this->assertSame('350.00', (string) $new->company_commission_amount);
        $this->assertSame(number_format($expectedFee, 2, '.', ''), (string) $new->courier_fee_amount);
        $this->assertNotSame((string) $original->courier_fee_amount, (string) $new->courier_fee_amount);
        $this->assertSame(number_format(600.00 + $expectedFee, 2, '.', ''), (string) $new->customer_payable_amount);
        $this->assertNotNull($new->reseller_service_charge_snapshot);
    }

    public function test_unlocked_product_keeps_original_price_only_while_within_current_range(): void
    {
        $reseller = $this->makeReseller(['orders.create', 'orders.view']);
        $supplier = $this->makeSupplierUser();
        $this->assignSupplier($reseller, $supplier);
        $variant = $this->makeVariant($supplier, [
            'selling_price' => 0.00,
            'suggested_price_min' => 2500.00,
            'suggested_price_max' => 3500.00,
        ], false);

        $original = $this->makeCompletedOrder($reseller, OrderStatus::DELIVERED, [
            'supplier_id' => $supplier->id,
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 1, 'selected_selling_price' => 3000.00]],
        ]);

        $response = $this->postReorder($reseller, $original)->assertOk();
        $new = Order::query()->where('uuid', $response->json('data.uuid'))->with('items')->firstOrFail();
        $this->assertSame('3000.00', (string) $new->items->first()->unit_selling_price);

        $variant->forceFill(['suggested_price_min' => 3200.00, 'suggested_price_max' => 3800.00])->save();
        $before = $this->companyOrderCount($reseller);

        $rejected = $this->postReorder($reseller, $original)->assertStatus(422);

        $this->assertStringContainsString($variant->product->name, (string) $rejected->json('message'));
        $this->assertStringContainsString('between the suggested minimum and maximum', (string) $rejected->json('message'));
        $this->assertSame($before, $this->companyOrderCount($reseller));
    }

    public function test_old_shipment_payment_and_completion_data_are_not_copied(): void
    {
        $reseller = $this->makeReseller(['orders.create', 'orders.view']);
        $supplier = $this->makeSupplierUser();
        $this->assignSupplier($reseller, $supplier);
        $variant = $this->makeVariant($supplier);
        $courierSetup = $this->makeCourierSetup($supplier);

        $original = $this->makeCompletedOrder($reseller, OrderStatus::DELIVERED, [
            'supplier_id' => $supplier->id,
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
            'courier_id' => $courierSetup['courier']->id,
            'courier_service_id' => $courierSetup['service']->id,
            'courier_city_id' => $courierSetup['city']->id,
        ], $courierSetup);

        $this->assertNotNull($original->shipment);
        $this->assertCount(1, $original->paymentSubmissions);

        $response = $this->postReorder($reseller, $original)->assertOk();
        $new = Order::query()->where('uuid', $response->json('data.uuid'))->firstOrFail();

        $this->assertNull($new->shipment()->first());
        $this->assertSame(0, Shipment::query()->where('order_id', $new->id)->count());
        $this->assertSame(0, OrderPaymentSubmission::query()->where('order_id', $new->id)->count());
        $this->assertNull($new->delivered_at);
        $this->assertNull($new->returned_at);
        $this->assertNull($new->confirmed_at);
        $this->assertNull($new->discount_locked_at);
        $this->assertNull($new->cancelled_at);
        $this->assertNull($new->cca_id);
        $this->assertFalse((bool) $new->return_is_damaged);
        $this->assertNull($new->return_reason);
        $this->assertSame(
            [OrderStatus::PENDING->value],
            $new->statusHistories()->get()->map(fn ($history) => $history->to_status->value)->all(),
        );
    }

    public function test_inactive_or_removed_products_are_rejected_without_creating_an_order(): void
    {
        $reseller = $this->makeReseller(['orders.create', 'orders.view']);
        $supplier = $this->makeSupplierUser();
        $this->assignSupplier($reseller, $supplier);
        $variant = $this->makeVariant($supplier);

        $original = $this->makeCompletedOrder($reseller, OrderStatus::DELIVERED, [
            'supplier_id' => $supplier->id,
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
        ]);

        $variant->forceFill(['is_active' => false])->save();
        $before = $this->companyOrderCount($reseller);

        $response = $this->postReorder($reseller, $original)->assertStatus(422);
        $this->assertStringContainsString('not available for ordering', (string) $response->json('message'));
        $this->assertStringContainsString($variant->product->name, (string) $response->json('message'));

        $variant->forceFill(['is_active' => true])->save();
        $variant->product->forceFill(['status' => ProductStatus::INACTIVE->value])->save();

        $this->postReorder($reseller, $original)->assertStatus(422);

        $this->assertSame($before, $this->companyOrderCount($reseller));
        $this->assertSame(OrderStatus::DELIVERED, $original->fresh()->status);
    }

    public function test_cross_company_reorder_is_rejected(): void
    {
        $owner = $this->makeReseller(['orders.create', 'orders.view']);
        $supplier = $this->makeSupplierUser();
        $this->assignSupplier($owner, $supplier);
        $variant = $this->makeVariant($supplier);

        $original = $this->makeCompletedOrder($owner, OrderStatus::DELIVERED, [
            'supplier_id' => $supplier->id,
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
        ]);

        $intruder = $this->makeReseller(['orders.create', 'orders.view']);
        $this->assignSupplier($intruder, $supplier);

        $this->postReorder($intruder, $original)->assertNotFound();

        $this->assertSame(0, $this->companyOrderCount($intruder));
        $this->assertSame(1, $this->companyOrderCount($owner));
    }

    public function test_user_without_orders_create_permission_is_rejected(): void
    {
        $reseller = $this->makeReseller(['orders.view']);
        $supplier = $this->makeSupplierUser();
        $this->assignSupplier($reseller, $supplier);
        $variant = $this->makeVariant($supplier);

        $original = $this->makeCompletedOrder($reseller, OrderStatus::DELIVERED, [
            'supplier_id' => $supplier->id,
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
        ]);

        $this->postReorder($reseller, $original)->assertForbidden();
        $this->assertSame(1, $this->companyOrderCount($reseller));

        $rows = $this->completedRows($reseller);
        $this->assertFalse($this->row($rows, $original->order_number)['can_reorder']);
        $this->assertNull($this->row($rows, $original->order_number)['reorder_url']);
    }

    public function test_cca_may_only_reorder_orders_assigned_to_them(): void
    {
        $owner = $this->makeReseller(['orders.create', 'orders.view']);
        $supplier = $this->makeSupplierUser();
        $this->assignSupplier($owner, $supplier);
        $variant = $this->makeVariant($supplier);
        $cca = $this->makeCca($owner, ['orders.create', 'orders.view']);
        $otherCca = $this->makeCca($owner, ['orders.create', 'orders.view']);

        $assigned = $this->makeCompletedOrder($owner, OrderStatus::DELIVERED, [
            'supplier_id' => $supplier->id,
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
        ]);
        $assigned->forceFill(['cca_id' => $cca->id])->save();

        $foreign = $this->makeCompletedOrder($owner, OrderStatus::RETURNED, [
            'supplier_id' => $supplier->id,
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
        ]);
        $foreign->forceFill(['cca_id' => $otherCca->id])->save();

        $before = $this->companyOrderCount($owner);

        $this->postReorder($cca, $foreign)
            ->assertStatus(422)
            ->assertJsonPath('message', 'You can only update orders currently assigned to you.');
        $this->assertSame($before, $this->companyOrderCount($owner));

        $rows = $this->completedRows($cca);
        $this->assertTrue($this->row($rows, $assigned->order_number)['can_reorder']);
        $this->assertFalse($this->row($rows, $foreign->order_number)['can_reorder']);

        $response = $this->postReorder($cca, $assigned)->assertOk();
        $new = Order::query()->where('uuid', $response->json('data.uuid'))->firstOrFail();

        $this->assertSame(OrderStatus::PENDING, $new->status);
        $this->assertSame((int) $owner->id, (int) $new->reseller_id);
        $this->assertSame((int) $cca->id, (int) $new->cca_id);
        $this->assertSame($before + 1, $this->companyOrderCount($owner));
    }

    public function test_repeated_submission_with_same_key_does_not_create_duplicate_orders(): void
    {
        $reseller = $this->makeReseller(['orders.create', 'orders.view']);
        $supplier = $this->makeSupplierUser();
        $this->assignSupplier($reseller, $supplier);
        $variant = $this->makeVariant($supplier);

        $original = $this->makeCompletedOrder($reseller, OrderStatus::DELIVERED, [
            'supplier_id' => $supplier->id,
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
        ]);

        $key = (string) Str::uuid();
        $first = $this->postReorder($reseller, $original, $key)->assertOk();
        $second = $this->postReorder($reseller, $original, $key)->assertOk();

        $this->assertSame($first->json('data.uuid'), $second->json('data.uuid'));
        $first->assertJsonPath('data.replay_protected', true);
        $second->assertJsonPath('data.replayed', true);
        $second->assertJsonPath('data.replay_protected', true);
        $this->assertSame(2, $this->companyOrderCount($reseller));
    }

    public function test_throwing_result_cache_after_commit_still_returns_created_order(): void
    {
        $reseller = $this->makeReseller(['orders.create', 'orders.view']);
        $supplier = $this->makeSupplierUser();
        $this->assignSupplier($reseller, $supplier);
        $variant = $this->makeVariant($supplier);

        $original = $this->makeCompletedOrder($reseller, OrderStatus::DELIVERED, [
            'supplier_id' => $supplier->id,
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
        ]);

        Exceptions::fake();
        $this->useReorderCacheStore(new class extends ArrayStore
        {
            public function put($key, $value, $seconds)
            {
                throw new RuntimeException('Cache backend unavailable.');
            }
        });

        $response = $this->postReorder($reseller, $original)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.replayed', false)
            ->assertJsonPath('data.replay_protected', false);

        $new = Order::query()->where('uuid', $response->json('data.uuid'))->firstOrFail();
        $this->assertSame(OrderStatus::PENDING, $new->status);
        $this->assertSame(1, OrderComment::query()->where('order_id', $new->id)->count());
        $this->assertSame(2, $this->companyOrderCount($reseller));

        Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'Cache backend unavailable.');
    }

    public function test_result_cache_returning_false_is_reported_and_not_claimed_as_protected(): void
    {
        $reseller = $this->makeReseller(['orders.create', 'orders.view']);
        $supplier = $this->makeSupplierUser();
        $this->assignSupplier($reseller, $supplier);
        $variant = $this->makeVariant($supplier);

        $original = $this->makeCompletedOrder($reseller, OrderStatus::DELIVERED, [
            'supplier_id' => $supplier->id,
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
        ]);

        Exceptions::fake();
        $this->useReorderCacheStore(new class extends ArrayStore
        {
            public function put($key, $value, $seconds)
            {
                return false;
            }
        });

        $response = $this->postReorder($reseller, $original)
            ->assertOk()
            ->assertJsonPath('data.replay_protected', false);

        $new = Order::query()->where('uuid', $response->json('data.uuid'))->firstOrFail();
        $this->assertSame(OrderStatus::PENDING, $new->status);
        $this->assertSame(2, $this->companyOrderCount($reseller));

        Exceptions::assertReported(fn (RuntimeException $e) => str_contains(
            $e->getMessage(),
            'Re-order idempotency result for order '.$new->order_number.' (source '.$original->order_number.') could not be cached.',
        ));
    }

    public function test_reorder_lock_is_held_for_120_seconds(): void
    {
        $reseller = $this->makeReseller(['orders.create', 'orders.view']);
        $supplier = $this->makeSupplierUser();
        $this->assignSupplier($reseller, $supplier);
        $variant = $this->makeVariant($supplier);

        $original = $this->makeCompletedOrder($reseller, OrderStatus::DELIVERED, [
            'supplier_id' => $supplier->id,
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
        ]);

        $store = new class extends ArrayStore
        {
            /** @var list<array{name: string, seconds: int}> */
            public array $requestedLocks = [];

            public function lock($name, $seconds = 0, $owner = null)
            {
                $this->requestedLocks[] = ['name' => (string) $name, 'seconds' => (int) $seconds];

                return parent::lock($name, $seconds, $owner);
            }
        };
        $this->useReorderCacheStore($store);

        $this->postReorder($reseller, $original)->assertOk();

        $this->assertSame([
            ['name' => app(ResellerReorderService::class)->lockName($original), 'seconds' => 120],
        ], $store->requestedLocks);
    }

    public function test_completed_orders_script_keeps_idempotency_key_on_409_and_server_errors(): void
    {
        $reseller = $this->makeReseller(['orders.create', 'orders.view']);

        $script = $this->completedOrdersScript(
            $this->actingAs($reseller)
                ->get(route('orders.index', ['workspace' => 'archived']))
                ->assertOk()
                ->getContent()
        );

        $keepKey = $this->jsFunctionBody($script, 'keepKeyForRetry');
        $this->assertStringContainsString(
            'reorderState.uncertainKeys[reorderState.order.reorder_url] = reorderState.idempotencyKey;',
            $keepKey
        );
        $this->assertStringContainsString('reorderState.retryable = true;', $keepKey);
        $this->assertStringContainsString("showReorderNotice('warning', message);", $keepKey);
        $this->assertStringNotContainsString('newIdempotencyKey', $keepKey);
        $this->assertStringNotContainsString('closeReorderModal', $keepKey);
        $this->assertStringNotContainsString("idempotencyKey = ''", $keepKey);

        $submit = $this->jsFunctionBody($script, 'submitReorder');
        $conflict = strpos($submit, "if (response.status === 409) {\n            keepKeyForRetry('This re-order is still processing. Please retry in a moment.');\n            return;");
        $serverError = strpos($submit, "if (response.status >= 500) {\n            keepKeyForRetry(");
        $networkError = strpos($submit, "} catch (error) {\n            keepKeyForRetry(");
        $definitive = strpos($submit, 'forgetUncertainKey(order);', (int) $serverError);
        $closesModal = strpos($submit, 'closeReorderModal();');

        $this->assertNotFalse($conflict, 'HTTP 409 must keep the modal open with the same key.');
        $this->assertNotFalse($serverError, 'HTTP 5xx must keep the same key for a retry.');
        $this->assertNotFalse($networkError, 'Network failures must keep the same key for a retry.');
        $this->assertNotFalse($definitive);
        $this->assertNotFalse($closesModal);
        $this->assertLessThan($definitive, $conflict);
        $this->assertLessThan($definitive, $serverError);
        $this->assertLessThan($closesModal, $conflict);
        $this->assertLessThan($closesModal, $serverError);

        $open = $this->jsFunctionBody($script, 'openReorderModal');
        $this->assertStringContainsString(
            'reorderState.idempotencyKey = uncertainKey || newIdempotencyKey();',
            $open,
            'Reopening the modal after an uncertain result must reuse the pending key.'
        );
    }

    public function test_concurrent_submission_is_rejected_while_reorder_lock_is_held(): void
    {
        $reseller = $this->makeReseller(['orders.create', 'orders.view']);
        $supplier = $this->makeSupplierUser();
        $this->assignSupplier($reseller, $supplier);
        $variant = $this->makeVariant($supplier);

        $original = $this->makeCompletedOrder($reseller, OrderStatus::DELIVERED, [
            'supplier_id' => $supplier->id,
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
        ]);

        $lock = Cache::lock(app(ResellerReorderService::class)->lockName($original), 30);
        $this->assertTrue($lock->get());

        try {
            $this->postReorder($reseller, $original)->assertStatus(409);
            $this->assertSame(1, $this->companyOrderCount($reseller));
        } finally {
            $lock->release();
        }

        $this->postReorder($reseller, $original)->assertOk();
        $this->assertSame(2, $this->companyOrderCount($reseller));
    }

    public function test_idempotency_key_is_required(): void
    {
        $reseller = $this->makeReseller(['orders.create', 'orders.view']);
        $supplier = $this->makeSupplierUser();
        $this->assignSupplier($reseller, $supplier);
        $variant = $this->makeVariant($supplier);

        $original = $this->makeCompletedOrder($reseller, OrderStatus::DELIVERED, [
            'supplier_id' => $supplier->id,
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
        ]);

        $this->actingAs($reseller)
            ->postJson(route('orders.reorder', ['order' => $original->uuid]), [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('idempotency_key');

        $this->assertSame(1, $this->companyOrderCount($reseller));
    }

    public function test_potential_duplicate_requires_explicit_override(): void
    {
        $reseller = $this->makeReseller(['orders.create', 'orders.view']);
        $supplier = $this->makeSupplierUser();
        $this->assignSupplier($reseller, $supplier);
        $variant = $this->makeVariant($supplier);
        $phone = '070'.random_int(1000000, 9999999);

        $original = $this->makeCompletedOrder($reseller, OrderStatus::DELIVERED, [
            'supplier_id' => $supplier->id,
            'primary_phone' => $phone,
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
        ]);

        $inFlight = app(ResellerManualOrderService::class)->create($reseller, $this->orderInput([
            'supplier_id' => $supplier->id,
            'primary_phone' => $phone,
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
        ]));
        $inFlight->forceFill(['status' => OrderStatus::DISPATCHED])->save();

        $before = $this->companyOrderCount($reseller);

        $warning = $this->postReorder($reseller, $original)->assertStatus(422);
        $this->assertSame($inFlight->order_number, $warning->json('duplicate_orders.0.order_number'));
        $this->assertSame($before, $this->companyOrderCount($reseller));

        $this->postReorder($reseller, $original, null, ['duplicate_warning_overridden' => true])->assertOk();
        $this->assertSame($before + 1, $this->companyOrderCount($reseller));
    }

    public function test_new_order_gets_unique_number_and_records_original_reference(): void
    {
        $reseller = $this->makeReseller(['orders.create', 'orders.view']);
        $supplier = $this->makeSupplierUser();
        $this->assignSupplier($reseller, $supplier);
        $variant = $this->makeVariant($supplier);

        $original = $this->makeCompletedOrder($reseller, OrderStatus::DELIVERED, [
            'supplier_id' => $supplier->id,
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
        ]);

        $first = Order::query()->where('uuid', $this->postReorder($reseller, $original)->json('data.uuid'))->firstOrFail();
        $second = Order::query()->where('uuid', $this->postReorder($reseller, $original)->json('data.uuid'))->firstOrFail();

        $numbers = [$original->order_number, $first->order_number, $second->order_number];
        $this->assertNotContains(null, $numbers);
        $this->assertCount(3, array_unique($numbers));

        $comment = OrderComment::query()->where('order_id', $first->id)->sole();
        $this->assertSame(OrderCommentContextType::SYSTEM, $comment->context_type);
        $this->assertSame((string) $original->uuid, (string) $comment->context_ref);
        $this->assertStringContainsString((string) $original->order_number, (string) $comment->body);
        $this->assertSame((int) $reseller->id, (int) $comment->author_user_id);
    }

    public function test_completed_orders_page_renders_reorder_action_for_eligible_rows(): void
    {
        $reseller = $this->makeReseller(['orders.create', 'orders.view']);
        $supplier = $this->makeSupplierUser();
        $this->assignSupplier($reseller, $supplier);
        $variant = $this->makeVariant($supplier);

        $original = $this->makeCompletedOrder($reseller, OrderStatus::DELIVERED, [
            'supplier_id' => $supplier->id,
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
        ]);

        $content = $this->actingAs($reseller)
            ->get(route('orders.index', ['workspace' => 'archived']))
            ->assertOk()
            ->assertSee('id="completedReorderModal"', false)
            ->assertSee('order-reorder-btn', false)
            ->getContent();

        $row = $this->row($this->ordersFrom($content), $original->order_number);
        $this->assertTrue($row['can_reorder']);
        $this->assertSame(route('orders.reorder', ['order' => $original->uuid]), $row['reorder_url']);
    }

    public function test_reorder_show_page_displays_reorder_type_and_keeps_manual_source(): void
    {
        $reseller = $this->makeReseller(['orders.create', 'orders.view']);
        $supplier = $this->makeSupplierUser();
        $this->assignSupplier($reseller, $supplier);
        $variant = $this->makeVariant($supplier);

        $original = $this->makeCompletedOrder($reseller, OrderStatus::DELIVERED, [
            'supplier_id' => $supplier->id,
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
        ]);

        $createdUuid = (string) $this->postReorder($reseller, $original)->assertOk()->json('data.uuid');
        $created = Order::query()->where('uuid', $createdUuid)->firstOrFail();

        $this->actingAs($reseller)
            ->get(route('orders.show', $created))
            ->assertOk()
            ->assertSee('Order type')
            ->assertSee('>REORDER</div>', false)
            ->assertSee('Manual');
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function postReorder(User $actor, Order $order, ?string $key = null, array $extra = []): TestResponse
    {
        return $this->actingAs($actor)->postJson(
            route('orders.reorder', ['order' => $order->uuid]),
            ['idempotency_key' => $key ?? (string) Str::uuid(), ...$extra],
        );
    }

    /**
     * Swap the cache repository injected into ResellerReorderService for this test.
     */
    private function useReorderCacheStore(ArrayStore $store): void
    {
        $this->app->instance(CacheRepositoryContract::class, new CacheRepository($store));
    }

    private function completedOrdersScript(string $html): string
    {
        $marker = "document.getElementById('resellerCompletedOrdersPage')";
        $position = strpos($html, $marker);
        $this->assertNotFalse($position);
        $open = strrpos(substr($html, 0, $position), '<script');
        $close = strpos($html, '</script>', $position);
        $this->assertNotFalse($open);
        $this->assertNotFalse($close);

        return str_replace("\r\n", "\n", substr($html, $open, $close - $open));
    }

    private function jsFunctionBody(string $script, string $name): string
    {
        $start = strpos($script, 'function '.$name.'(');
        $this->assertNotFalse($start, "Function {$name} not found in completed orders script.");
        $braceStart = strpos($script, '{', $start);
        $depth = 0;

        for ($i = $braceStart, $length = strlen($script); $i < $length; $i++) {
            if ($script[$i] === '{') {
                $depth++;
            } elseif ($script[$i] === '}' && --$depth === 0) {
                return substr($script, $braceStart, $i - $braceStart + 1);
            }
        }

        $this->fail("Function {$name} body is not balanced.");
    }

    private function companyOrderCount(User $actor): int
    {
        return Order::query()->where('reseller_company_id', $actor->company_id)->count();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function completedRows(User $actor): array
    {
        return $this->ordersFrom(
            $this->actingAs($actor)
                ->get(route('orders.index', ['workspace' => 'archived']))
                ->assertOk()
                ->getContent()
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function ordersFrom(string $html): array
    {
        $this->assertSame(1, preg_match("/data-orders='([^']*)'/", $html, $matches));
        $orders = json_decode($matches[1], true);
        $this->assertIsArray($orders);

        return $orders;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function row(array $rows, string $orderNumber): array
    {
        foreach ($rows as $row) {
            if (($row['order_number'] ?? null) === $orderNumber) {
                return $row;
            }
        }

        $this->fail('Completed row not found for '.$orderNumber);
    }

    /**
     * Create through the real manual-order path, then complete it with lifecycle data
     * that must never be carried into a re-order.
     *
     * @param  array<string, mixed>  $overrides
     * @param  array{courier: Courier, service: CourierService, city: CourierCity}|null  $courierSetup
     */
    private function makeCompletedOrder(User $reseller, OrderStatus $status, array $overrides, ?array $courierSetup = null): Order
    {
        $order = app(ResellerManualOrderService::class)->create($reseller, $this->orderInput($overrides));
        $completedAt = now()->subDay();

        $order->forceFill([
            'status' => $status,
            'confirmed_at' => now()->subDays(3),
            'discount_locked_at' => now()->subDays(3),
            'delivered_at' => $status === OrderStatus::DELIVERED ? $completedAt : null,
            'returned_at' => $status === OrderStatus::RETURNED ? $completedAt : null,
            'return_is_damaged' => $status === OrderStatus::RETURNED,
            'return_reason' => $status === OrderStatus::RETURNED ? ResellerReturnReason::OTHER : null,
        ])->save();

        $courier = $courierSetup ?? $this->makeCourierSetup(User::query()->findOrFail($order->supplier_id));
        $market = $this->marketByCode('lk');

        Shipment::query()->create([
            'uuid' => (string) Str::uuid(),
            'order_id' => $order->id,
            'supplier_id' => $order->supplier_id,
            'courier_id' => $courier['courier']->id,
            'courier_service_id' => $courier['service']->id,
            'courier_city_id' => $courier['city']->id,
            'currency_id' => $market->currency_id,
            'tracking_number' => 'TRK'.Str::upper(Str::random(10)),
            'status' => $status === OrderStatus::DELIVERED ? ShipmentStatus::DELIVERED : ShipmentStatus::CANCELLED,
            'booked_at' => now()->subDays(3),
            'booked_by' => $reseller->id,
        ]);

        OrderPaymentSubmission::query()->create([
            'uuid' => (string) Str::uuid(),
            'order_id' => $order->id,
            'method' => OrderPaymentMethod::BANK_TRANSFER,
            'review_status' => OrderPaymentReviewStatus::APPROVED,
            'reference_number' => 'REF-'.Str::upper(Str::random(6)),
            'amount' => $order->customer_payable_amount,
            'description' => 'Original payment proof',
            'submitted_by_user_id' => $reseller->id,
            'submitted_by_company_id' => $reseller->company_id,
            'submitted_at' => now()->subDays(3),
        ]);

        return $order->fresh(['items', 'address', 'shipment', 'paymentSubmissions']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function orderInput(array $overrides = []): array
    {
        return array_merge([
            'market_id' => $this->marketByCode('lk')->id,
            'supplier_id' => 0,
            'customer_name' => 'Reorder Customer',
            'primary_phone' => '070'.random_int(1000000, 9999999),
            'address_line1' => '12 Test Street',
            'city_name' => 'Colombo',
            'district_name' => 'Colombo',
            'items' => [],
            'discount_amount' => 0,
            'intent' => ResellerManualOrderService::INTENT_SEND_TO_CALL_CENTER,
            'assignment_target' => ResellerManualOrderService::ASSIGNMENT_UNASSIGNED,
        ], $overrides);
    }

    /**
     * @return array{courier: Courier, service: CourierService, city: CourierCity}
     */
    private function makeCourierSetup(User $supplier): array
    {
        $market = $this->marketByCode('lk');

        $courier = Courier::query()->create([
            'code' => 'RO'.strtoupper(substr(uniqid(), -5)),
            'name' => 'Reorder Courier',
            'is_active' => true,
        ]);

        $service = CourierService::query()->create([
            'courier_id' => $courier->id,
            'code' => 'COD',
            'name' => 'Cash on Delivery',
            'external_service_id' => 'ext-cod',
            'is_active' => true,
        ]);

        $city = CourierCity::query()->create([
            'courier_id' => $courier->id,
            'district_name' => 'Colombo',
            'city_name' => 'Colombo 03',
            'external_city_code' => 'CMB03-'.Str::lower(Str::random(4)),
            'external_district_code' => 'COL',
            'is_active' => true,
        ]);

        CourierMarketPricing::query()->create([
            'courier_id' => $courier->id,
            'market_id' => $market->id,
            'currency_id' => $market->currency_id,
            'first_kg_fee' => 600.00,
            'additional_kg_fee' => 100.00,
            'is_active' => true,
        ]);

        SupplierCourierAccount::query()->create([
            'supplier_id' => $supplier->id,
            'courier_id' => $courier->id,
            'account_label' => 'Primary',
            'credentials_encrypted' => Crypt::encryptString(json_encode(['api_key' => 'secret'], JSON_THROW_ON_ERROR)),
            'is_active' => true,
        ]);

        return compact('courier', 'service', 'city');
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

    /**
     * @param  list<string>  $permissionSlugs
     */
    private function syncRolePermissions(Role $role, array $permissionSlugs): void
    {
        $portal = $this->resellerPortal();
        $permissionIds = [];

        foreach ($permissionSlugs as $slug) {
            $permissionIds[] = Permission::query()->firstOrCreate(
                ['portal_id' => $portal->id, 'slug' => $slug],
                [
                    'uuid' => (string) Str::uuid(),
                    'module' => 'Orders',
                    'group' => 'Orders',
                    'name' => $slug,
                    'description' => null,
                    'sort_order' => 10,
                ]
            )->id;
        }

        $role->permissions()->sync($permissionIds);
    }

    /**
     * @param  list<string>  $permissionSlugs
     */
    private function makeReseller(array $permissionSlugs): User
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
            'email' => $company->email,
            'phone' => $company->phone,
            'password' => Hash::make('password'),
            'user_type' => UserType::OWNER->value,
            'status' => UserStatus::ACTIVE->value,
            'phone_verified_at' => now(),
        ]);

        $company->forceFill(['owner_user_id' => $user->id])->save();
        $this->configureResellerCompany($company, ['lk']);

        $role = Role::query()->create([
            'uuid' => (string) Str::uuid(),
            'portal_id' => $portal->id,
            'company_id' => null,
            'slug' => 'owner-reorder-'.Str::lower(Str::random(6)),
            'name' => 'Owner Reorder Test',
            'description' => 'Owner Reorder Test',
            'is_system' => false,
        ]);

        $this->syncRolePermissions($role, $permissionSlugs);
        $user->forceFill(['role_id' => $role->id])->save();

        return $user->fresh(['company', 'role']);
    }

    /**
     * @param  list<string>  $permissionSlugs
     */
    private function makeCca(User $owner, array $permissionSlugs): User
    {
        $portal = $this->resellerPortal();
        $role = Role::query()->firstOrCreate(
            ['portal_id' => $portal->id, 'slug' => 'call-center-agent'],
            ['name' => 'Call Center Agent', 'is_system' => true, 'uuid' => (string) Str::uuid()]
        );
        $this->syncRolePermissions($role, $permissionSlugs);

        $cca = User::query()->create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $owner->company_id,
            'role_id' => $role->id,
            'user_type' => UserType::EMPLOYEE->value,
            'phone' => '071'.random_int(1000000, 9999999),
            'email' => 'cca-'.Str::uuid().'@feeder.local',
            'password' => Hash::make('password'),
            'status' => UserStatus::ACTIVE->value,
            'phone_verified_at' => now(),
        ]);

        return $cca->fresh(['company', 'role']);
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
            'name' => 'Supplier '.Str::upper(Str::random(4)),
            'email' => 'supplier-'.Str::uuid().'@feeder.local',
            'phone' => '077'.random_int(100000, 999999),
            'registration_number' => 'REG-'.Str::random(6),
            'status' => CompanyStatus::ACTIVE->value,
            'operation_market_id' => $this->marketByCode('lk')->id,
        ]);

        $user = User::query()->create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'email' => $company->email,
            'phone' => $company->phone,
            'password' => Hash::make('password'),
            'user_type' => UserType::OWNER->value,
            'status' => UserStatus::ACTIVE->value,
            'phone_verified_at' => now(),
        ]);

        $company->forceFill(['owner_user_id' => $user->id])->save();

        return $user->fresh('company');
    }

    private function assignSupplier(User $reseller, User $supplier): void
    {
        ResellerSupplierAssignment::query()->create([
            'reseller_id' => $reseller->id,
            'supplier_id' => $supplier->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $variantOverrides
     */
    private function makeVariant(User $supplier, array $variantOverrides = [], bool $priceLocked = true): ProductVariant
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
            'price_locked' => $priceLocked,
            'created_by' => $supplier->id,
            'updated_by' => $supplier->id,
        ]);

        return ProductVariant::query()->create(array_merge([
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
        ], $variantOverrides))->load('product');
    }
}
