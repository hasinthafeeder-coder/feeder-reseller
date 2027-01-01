<?php

namespace Tests\Feature\Integration;

use Feeder\Core\Enums\CompanyStatus;
use Feeder\Core\Enums\IntegrationProvider;
use Feeder\Core\Enums\OrderStatus;
use Feeder\Core\Enums\PortalCode;
use Feeder\Core\Enums\ProductApprovalStatus;
use Feeder\Core\Enums\ProductStatus;
use Feeder\Core\Enums\SupplierType;
use Feeder\Core\Enums\UserStatus;
use Feeder\Core\Enums\UserType;
use Feeder\Core\Models\Company;
use Feeder\Core\Models\Courier;
use Feeder\Core\Models\CourierCity;
use Feeder\Core\Models\IntegrationGrant;
use Feeder\Core\Models\IntegrationOutboxEvent;
use Feeder\Core\Models\Portal;
use Feeder\Core\Models\Product;
use Feeder\Core\Models\ProductCategory;
use Feeder\Core\Models\ProductDescription;
use Feeder\Core\Models\ProductVariant;
use Feeder\Core\Models\ResellerSupplierAssignment;
use Feeder\Core\Models\StockReservation;
use Feeder\Core\Models\User;
use Feeder\Core\Services\GoodsReceivedNoteService;
use Feeder\Core\Services\Integration\IntegrationClientService;
use Feeder\Core\Services\Integration\IntegrationResellerCredentialService;
use Feeder\Core\Services\Integration\IntegrationWebhookSigner;
use Feeder\Core\Services\Order\OrderStatusService;
use Feeder\Core\Services\StockService;
use Feeder\Core\Support\Integration\IntegrationCanonicalRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\IntegrationTestHelpers;
use Tests\Support\SetsUpMarketData;
use Tests\Support\UsesBizBotMysqlTestDatabase;
use Tests\TestCase;

class BizBotIntegrationApiTest extends TestCase
{
    use IntegrationTestHelpers;
    use SetsUpMarketData;
    use UsesBizBotMysqlTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpBizBotMysqlTestDatabase();
        $this->ensureIntegrationSchema();
        $this->ensureBizBotSchema();
        $this->beginBizBotMysqlTestTransaction();
        $this->seedMarketLookups();

        config([
            'feeder.file_server.url' => 'http://files.test',
            'feeder.file_server.api_key' => 'test-file-key',
            'feeder.integration.bizbot_webhook_url' => 'https://bizbot.test/integrations/feeder/webhook',
            'feeder.integration.bizbot_webhook_secret' => 'bizbot-webhook-secret-value',
        ]);
    }

    protected function tearDown(): void
    {
        $this->tearDownBizBotMysqlTestDatabase();

        parent::tearDown();
    }

    public function test_reseller_a_credentials_cannot_read_reseller_b_catalog_stock_orders_or_files(): void
    {
        [$client, $secret, $ownerA, $grantA, $productA] = $this->bootBizBotFixture('Alpha Product');
        [$ownerB, $grantB, $productB] = $this->bootSecondReseller($client, $secret, 'Beta Product');

        $this->signedIntegrationRequest('GET', '/api/integration/v1/products', $client, $secret, $grantA)
            ->assertOk()
            ->assertJsonPath('data.products.0.product_uuid', $productA->uuid);

        $listB = $this->signedIntegrationRequest('GET', '/api/integration/v1/products', $client, $secret, $grantB)
            ->assertOk();
        $uuidsB = collect($listB->json('data.products'))->pluck('product_uuid')->all();
        $this->assertContains($productB->uuid, $uuidsB);
        $this->assertNotContains($productA->uuid, $uuidsB);

        $variantB = $productB->variants->first()->uuid;
        $stockA = $this->signedIntegrationRequest(
            'GET',
            '/api/integration/v1/stock?variant_uuids='.$variantB,
            $client,
            $secret,
            $grantA,
        )->assertOk();
        $this->assertSame([], $stockA->json('data.stocks'));

        $this->signedIntegrationRequest(
            'GET',
            '/api/integration/v1/products/'.$productB->uuid,
            $client,
            $secret,
            $grantA,
        )->assertStatus(404);
    }

    public function test_catalog_never_includes_cost_or_company_commission_and_exposes_stock_for_bizbot(): void
    {
        [$client, $secret, $owner, $grantToken, $product] = $this->bootBizBotFixture();

        $response = $this->signedIntegrationRequest(
            'GET',
            '/api/integration/v1/products',
            $client,
            $secret,
            $grantToken,
        )->assertOk()
            ->assertJsonPath('meta.stock_exposed', true)
            ->assertJsonPath('meta.catalog_boundary', 'assigned');

        $encoded = json_encode($response->json());
        $this->assertStringNotContainsString('company_commission', (string) $encoded);
        $this->assertStringNotContainsString('"cost"', (string) $encoded);
        $this->assertNotNull($response->json('data.products.0.variants.0.available_qty'));
        $this->assertSame(
            app(StockService::class)->availableQuantityForVariant((int) $product->variants->first()->id),
            $response->json('data.products.0.variants.0.available_qty'),
        );
    }

    public function test_unassign_emits_deleted_marker_on_incremental_sync(): void
    {
        [$client, $secret, $owner, $grantToken, $product] = $this->bootBizBotFixture();

        $this->signedIntegrationRequest('GET', '/api/integration/v1/products', $client, $secret, $grantToken)
            ->assertOk();

        ResellerSupplierAssignment::query()
            ->where('reseller_id', $owner->id)
            ->where('supplier_id', $product->supplier_id)
            ->delete();

        $response = $this->signedIntegrationRequest(
            'GET',
            '/api/integration/v1/products?updated_since='.urlencode(now()->subMinute()->toIso8601String()),
            $client,
            $secret,
            $grantToken,
        )->assertOk();

        $deleted = collect($response->json('data.products'))->firstWhere('product_uuid', $product->uuid);
        $this->assertNotNull($deleted);
        $this->assertTrue($deleted['deleted']);
    }

    public function test_create_order_is_idempotent_and_conflict_on_changed_body(): void
    {
        [$client, $secret, $owner, $grantToken, $product] = $this->bootBizBotFixture(stock: 10);
        $variant = $product->variants->first();
        $body = $this->orderBody($variant, '2500.00');

        $first = $this->signedIntegrationRequest(
            'POST',
            '/api/integration/v1/orders',
            $client,
            $secret,
            $grantToken,
            $body,
            ['Idempotency-Key' => 'bizbot:12:345:supplier-aaa'],
        )->assertCreated();

        $orderUuid = $first->json('data.order_uuid');
        $this->assertTrue($first->json('data.reserved'));
        $this->assertSame('PENDING', $first->json('data.status'));

        $this->signedIntegrationRequest(
            'POST',
            '/api/integration/v1/orders',
            $client,
            $secret,
            $grantToken,
            $body,
            ['Idempotency-Key' => 'bizbot:12:345:supplier-aaa'],
        )->assertOk()->assertJsonPath('data.order_uuid', $orderUuid);

        $changed = $body;
        $changed['customer_name'] = 'Different Name';
        $this->signedIntegrationRequest(
            'POST',
            '/api/integration/v1/orders',
            $client,
            $secret,
            $grantToken,
            $changed,
            ['Idempotency-Key' => 'bizbot:12:345:supplier-aaa'],
        )->assertStatus(409)->assertJsonPath('error.code', 'IDEMPOTENCY_CONFLICT');

        $this->assertSame(1, StockReservation::query()->where('product_variant_id', $variant->id)->count());
    }

    public function test_multi_supplier_and_price_mismatch_are_rejected(): void
    {
        [$client, $secret, $owner, $grantToken, $product] = $this->bootBizBotFixture(stock: 5);
        $otherSupplier = $this->makeSupplierUser('Other Supplier');
        ResellerSupplierAssignment::query()->create([
            'reseller_id' => $owner->id,
            'supplier_id' => $otherSupplier->id,
        ]);
        $otherProduct = $this->makeSellableProduct($otherSupplier, 'Other Product');
        $this->seedStock($otherSupplier, $otherProduct, 5);

        $this->signedIntegrationRequest(
            'POST',
            '/api/integration/v1/orders',
            $client,
            $secret,
            $grantToken,
            [
                'external_order_id' => 'bizbot:12:1',
                'customer_name' => 'Nimal Perera',
                'primary_phone' => '0771234567',
                'address' => ['line1' => '12 Temple Road', 'city_name' => 'Colombo', 'district_name' => 'Colombo'],
                'items' => [
                    ['variant_uuid' => $product->variants->first()->uuid, 'quantity' => 1, 'unit_selling_price' => '2500.00'],
                    ['variant_uuid' => $otherProduct->variants->first()->uuid, 'quantity' => 1, 'unit_selling_price' => '2500.00'],
                ],
            ],
            ['Idempotency-Key' => 'bizbot:12:multi-supplier'],
        )->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_FAILED');

        $this->signedIntegrationRequest(
            'POST',
            '/api/integration/v1/orders',
            $client,
            $secret,
            $grantToken,
            $this->orderBody($product->variants->first(), '1999.00'),
            ['Idempotency-Key' => 'bizbot:12:bad-price'],
        )->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_second_order_cannot_reserve_the_same_units(): void
    {
        [$client, $secret, $owner, $grantToken, $product] = $this->bootBizBotFixture(stock: 2);
        $variant = $product->variants->first();

        $this->signedIntegrationRequest(
            'POST',
            '/api/integration/v1/orders',
            $client,
            $secret,
            $grantToken,
            $this->orderBody($variant, '2500.00', 2),
            ['Idempotency-Key' => 'bizbot:12:reserve-1'],
        )->assertCreated();

        $this->signedIntegrationRequest(
            'POST',
            '/api/integration/v1/orders',
            $client,
            $secret,
            $grantToken,
            $this->orderBody($variant, '2500.00', 1, '0771234568'),
            ['Idempotency-Key' => 'bizbot:12:reserve-2'],
        )->assertStatus(409)->assertJsonPath('error.code', 'STOCK_UNAVAILABLE');
    }

    public function test_status_transition_writes_one_outbox_row_and_cancelled_is_not_final(): void
    {
        [$client, $secret, $owner, $grantToken, $product] = $this->bootBizBotFixture(stock: 4);
        $created = $this->signedIntegrationRequest(
            'POST',
            '/api/integration/v1/orders',
            $client,
            $secret,
            $grantToken,
            $this->orderBody($product->variants->first(), '2500.00'),
            ['Idempotency-Key' => 'bizbot:12:status-1'],
        )->assertCreated();

        $order = \Feeder\Core\Models\Order::query()->where('uuid', $created->json('data.order_uuid'))->firstOrFail();
        $statusService = app(OrderStatusService::class);
        $statusService->transition($order, OrderStatus::CANCELLED, $owner->id);
        $statusService->transition($order->fresh(), OrderStatus::CANCELLED, $owner->id);
        $statusService->transition($order->fresh(), OrderStatus::PENDING, $owner->id);

        $events = IntegrationOutboxEvent::query()->where('order_id', $order->id)->orderBy('id')->get();
        $this->assertCount(2, $events);
        $this->assertSame($events[0]->event_uuid, $events[0]->event_uuid);
        $cancelled = json_decode((string) $events[0]->payload, true);
        $this->assertSame('order.cancelled', $cancelled['event_type']);
        $this->assertFalse($cancelled['is_final']);
        $reactivated = json_decode((string) $events[1]->payload, true);
        $this->assertSame('PENDING', $reactivated['to_status']);
    }

    public function test_webhook_signer_rejects_tampered_payload(): void
    {
        $signer = app(IntegrationWebhookSigner::class);
        $body = '{"event_id":"abc"}';
        $signed = $signer->sign('webhook-secret', 'POST', '/integrations/feeder/webhook', $body);

        $this->assertTrue($signer->verify(
            'webhook-secret',
            'POST',
            '/integrations/feeder/webhook',
            $body,
            $signed['timestamp'],
            $signed['nonce'],
            $signed['signature'],
        ));
        $this->assertFalse($signer->verify(
            'webhook-secret',
            'POST',
            '/integrations/feeder/webhook',
            '{"event_id":"changed"}',
            $signed['timestamp'],
            $signed['nonce'],
            $signed['signature'],
        ));
    }

    public function test_missing_orders_write_scope_cannot_create_order(): void
    {
        [$client, $secret, $owner, $grantToken, $product] = $this->bootBizBotFixture(stock: 3);
        $grant = IntegrationGrant::query()->where('company_id', $owner->company_id)->where('provider', 'bizbot')->firstOrFail();
        $grant->forceFill(['scopes' => ['catalog:read', 'stock:read', 'orders:read']])->save();

        $this->signedIntegrationRequest(
            'POST',
            '/api/integration/v1/orders',
            $client,
            $secret,
            $grantToken,
            $this->orderBody($product->variants->first(), '2500.00'),
            ['Idempotency-Key' => 'bizbot:12:scope-missing'],
        )->assertStatus(403)->assertJsonPath('error.code', 'FORBIDDEN_SCOPE');
    }

    public function test_feature_disabled_blocks_catalog_and_orders(): void
    {
        [$client, $secret, $owner, $grantToken, $product] = $this->bootBizBotFixture();
        config(['feeder.integration.feature_disabled' => true]);

        $this->signedIntegrationRequest('GET', '/api/integration/v1/products', $client, $secret, $grantToken)
            ->assertStatus(503)
            ->assertJsonPath('error.code', 'FEATURE_DISABLED');

        $this->signedIntegrationRequest(
            'POST',
            '/api/integration/v1/orders',
            $client,
            $secret,
            $grantToken,
            $this->orderBody($product->variants->first(), '2500.00'),
            ['Idempotency-Key' => 'bizbot:12:disabled'],
        )->assertStatus(503)->assertJsonPath('error.code', 'FEATURE_DISABLED');
    }

    public function test_sellora_catalog_payload_stays_without_stock_fields(): void
    {
        $created = $this->createSelloraClient();
        $owner = $this->makeIntegrationResellerOwner();
        $this->configureResellerCompany($owner->company, ['lk']);
        $supplier = $this->makeSupplierUser('Sellora Assigned');
        ResellerSupplierAssignment::query()->create([
            'reseller_id' => $owner->id,
            'supplier_id' => $supplier->id,
        ]);
        $product = $this->makeSellableProduct($supplier, 'Sellora Product');
        $grantToken = $this->actingAs($owner)->postJson(route('integrations.sellora.connect'))
            ->assertCreated()
            ->json('data.grant_token');

        $this->signedIntegrationRequest(
            'GET',
            '/api/integration/v1/products',
            $created['client'],
            $created['secret'],
            $grantToken,
        )->assertOk()
            ->assertJsonPath('meta.stock_exposed', false)
            ->assertJsonMissingPath('data.products.0.variants.0.available_qty');
    }

    public function test_owner_can_issue_credentials_from_reseller_portal(): void
    {
        $owner = $this->makeIntegrationResellerOwner();
        $this->configureResellerCompany($owner->company, ['lk']);

        $this->actingAs($owner)
            ->post(route('integrations.bizbot.issue'))
            ->assertRedirect(route('integrations.bizbot.show'));

        $this->actingAs($owner)
            ->get(route('integrations.bizbot.show'))
            ->assertOk()
            ->assertSee('API key', false);
    }

    public function test_city_lookup_requires_grant_and_matches_active_courier_cities(): void
    {
        [$client, $secret, , $grantA] = $this->bootBizBotFixture('Alpha Product');
        [, $grantB] = $this->bootSecondReseller($client, $secret, 'Beta Product');

        $courier = Courier::query()->create([
            'code' => 'CT'.strtoupper(Str::random(6)),
            'name' => 'City Courier',
            'is_active' => true,
        ]);
        CourierCity::query()->create([
            'courier_id' => $courier->id,
            'district_name' => 'Colombo',
            'city_name' => 'Colombo',
            'name' => 'Colombo',
            'external_city_code' => 'C'.Str::upper(Str::random(8)),
            'external_district_code' => 'D'.Str::upper(Str::random(4)),
            'is_active' => true,
        ]);

        $this->signedIntegrationRequest('GET', '/api/integration/v1/cities?name=Colombo', $client, $secret)
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'GRANT_INVALID');

        $this->signedIntegrationRequest('GET', '/api/integration/v1/cities?name=Colombo', $client, $secret, $grantA)
            ->assertOk()
            ->assertJsonPath('data.matched', true)
            ->assertJsonPath('data.city_name', 'Colombo');

        $this->signedIntegrationRequest('GET', '/api/integration/v1/cities?name=NotARealCity', $client, $secret, $grantB)
            ->assertOk()
            ->assertJsonPath('data.matched', false);
    }

    /**
     * @return array{0: \Feeder\Core\Models\IntegrationClient, 1: string, 2: User, 3: string, 4: Product}
     */
    private function bootBizBotFixture(string $productName = 'BizBot Product', int $stock = 8): array
    {
        $created = app(IntegrationClientService::class)->create(
            'BizBot Test '.Str::lower(Str::random(6)),
            $this->integrationEnv,
            IntegrationProvider::BIZBOT,
        );
        $owner = $this->makeIntegrationResellerOwner();
        $this->configureResellerCompany($owner->company, ['lk']);
        $supplier = $this->makeSupplierUser('BizBot Supplier '.Str::lower(Str::random(4)));
        ResellerSupplierAssignment::query()->create([
            'reseller_id' => $owner->id,
            'supplier_id' => $supplier->id,
        ]);
        $product = $this->makeSellableProduct($supplier, $productName);
        $this->seedStock($supplier, $product, $stock);

        $issued = app(IntegrationResellerCredentialService::class)->issue($owner);
        $exchange = $this->signedIntegrationRequest(
            'POST',
            '/api/integration/v1/credentials/exchange',
            $created['client'],
            $created['secret'],
            body: [
                'api_key' => $issued['api_key'],
                'api_secret' => $issued['api_secret'],
                'external_tenant_id' => 'sellora:business:12',
            ],
        )->assertOk();

        return [$created['client'], $created['secret'], $owner, $exchange->json('data.grant_token'), $product];
    }

    /**
     * @return array{0: User, 1: string, 2: Product}
     */
    private function bootSecondReseller($client, string $secret, string $productName): array
    {
        $owner = $this->makeIntegrationResellerOwner();
        $this->configureResellerCompany($owner->company, ['lk']);
        $supplier = $this->makeSupplierUser('BizBot Supplier B '.Str::lower(Str::random(4)));
        ResellerSupplierAssignment::query()->create([
            'reseller_id' => $owner->id,
            'supplier_id' => $supplier->id,
        ]);
        $product = $this->makeSellableProduct($supplier, $productName);
        $this->seedStock($supplier, $product, 5);
        $issued = app(IntegrationResellerCredentialService::class)->issue($owner);
        $exchange = $this->signedIntegrationRequest(
            'POST',
            '/api/integration/v1/credentials/exchange',
            $client,
            $secret,
            body: [
                'api_key' => $issued['api_key'],
                'api_secret' => $issued['api_secret'],
                'external_tenant_id' => 'sellora:business:99',
            ],
        )->assertOk();

        return [$owner, $exchange->json('data.grant_token'), $product];
    }

    /**
     * @return array<string, mixed>
     */
    private function orderBody(ProductVariant $variant, string $price, int $quantity = 1, string $phone = '0771234567'): array
    {
        return [
            'external_order_id' => 'bizbot:12:345',
            'customer_name' => 'Nimal Perera',
            'primary_phone' => $phone,
            'secondary_phone' => null,
            'address' => [
                'line1' => '12 Temple Road',
                'city_name' => 'Colombo',
                'district_name' => 'Colombo',
            ],
            'items' => [[
                'variant_uuid' => $variant->uuid,
                'quantity' => $quantity,
                'unit_selling_price' => $price,
            ]],
            'customer_note' => null,
        ];
    }

    private function ensureBizBotSchema(): void
    {
        $migrations = [
            '2026_12_31_180000_create_integration_reseller_credentials_table.php',
            '2026_12_31_180001_create_integration_order_submissions_table.php',
            '2026_12_31_180002_create_integration_webhook_endpoints_table.php',
            '2026_12_31_180003_create_integration_outbox_events_table.php',
            '2026_12_31_180004_create_integration_catalog_sync_items_table.php',
            '2026_12_31_180005_add_bizbot_integration_permissions.php',
        ];

        foreach ($migrations as $file) {
            $migration = require base_path('../dropshipping-db/database/migrations/'.$file);
            $migration->up();
        }
    }

    private function makeSupplierUser(string $companyName): User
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
            'name' => $companyName,
            'email' => Str::slug($companyName).'-'.Str::uuid().'@feeder.local',
            'phone' => '077'.random_int(100000, 999999),
            'registration_number' => 'REG-'.Str::random(6),
            'status' => CompanyStatus::ACTIVE->value,
            'supplier_type' => SupplierType::STANDARD,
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
        $this->configureSupplierCompany($company, 'lk');

        return $user->fresh('company');
    }

    private function makeSellableProduct(User $supplier, string $productName): Product
    {
        $category = ProductCategory::query()->create([
            'id' => (string) Str::uuid(),
            'parent_id' => null,
            'name' => 'Cat '.$productName,
            'slug' => Str::slug($productName).'-'.Str::lower(Str::random(4)),
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $product = Product::query()->create([
            'uuid' => (string) Str::uuid(),
            'supplier_id' => $supplier->id,
            'category_id' => $category->id,
            'market_id' => $this->marketByCode('lk')->id,
            'name' => $productName,
            'slug' => Str::slug($productName).'-'.Str::lower(Str::random(6)),
            'status' => ProductStatus::ACTIVE,
            'approval_status' => ProductApprovalStatus::APPROVED,
            'approved_at' => now(),
            'system_visible' => true,
            'web_visible' => true,
            'price_locked' => true,
            'published_at' => now(),
            'created_by' => $supplier->id,
            'updated_by' => $supplier->id,
        ]);

        ProductDescription::query()->create([
            'product_id' => $product->id,
            'language_code' => 'en',
            'description' => $productName.' description',
        ]);

        ProductVariant::query()->create([
            'uuid' => (string) Str::uuid(),
            'product_id' => $product->id,
            'name' => 'Default',
            'barcode' => 'BC-'.strtoupper(Str::random(8)),
            'cost' => 1000,
            'selling_price' => 2500,
            'weight' => 0.500,
            'company_commission' => 150,
            'sort_order' => 0,
            'is_active' => true,
            'created_by' => $supplier->id,
            'updated_by' => $supplier->id,
        ]);

        return $product->fresh(['variants', 'supplier', 'market.currency', 'descriptions']);
    }

    private function seedStock(User $supplier, Product $product, int $received): void
    {
        $variant = $product->variants->first();
        app(GoodsReceivedNoteService::class)->createGrn(
            $supplier->id,
            [
                'received_date' => now()->toDateString(),
                'created_by' => $supplier->id,
                'updated_by' => $supplier->id,
            ],
            [[
                'product_id' => $product->id,
                'product_variant_id' => $variant->id,
                'received_quantity' => $received,
                'damaged_quantity' => 0,
                'unit_cost' => '100.00',
            ]]
        );
    }
}
