<?php

namespace Tests\Feature\Integration;

use Feeder\Core\Enums\CompanyStatus;
use Feeder\Core\Enums\PortalCode;
use Feeder\Core\Enums\ProductApprovalStatus;
use Feeder\Core\Enums\ProductStatus;
use Feeder\Core\Enums\SupplierType;
use Feeder\Core\Enums\UserStatus;
use Feeder\Core\Enums\UserType;
use Feeder\Core\Models\Company;
use Feeder\Core\Models\IntegrationGrant;
use Feeder\Core\Models\Portal;
use Feeder\Core\Models\Product;
use Feeder\Core\Models\ProductCategory;
use Feeder\Core\Models\ProductDescription;
use Feeder\Core\Models\ProductVariant;
use Feeder\Core\Models\ResellerSupplierAssignment;
use Feeder\Core\Models\User;
use Feeder\Core\Services\Integration\SelloraGrantService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Support\IntegrationTestHelpers;
use Tests\Support\SetsUpMarketData;
use Tests\Support\UsesMysqlTestDatabase;
use Tests\TestCase;

class SelloraCatalogApiTest extends TestCase
{
    use IntegrationTestHelpers;
    use SetsUpMarketData;
    use UsesMysqlTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpMysqlTestDatabase();
        $this->ensureIntegrationSchema();
        $this->seedMarketLookups();
    }

    protected function tearDown(): void
    {
        $this->tearDownMysqlTestDatabase();

        parent::tearDown();
    }

    public function test_authorized_grant_lists_eligible_products_with_verified_prices(): void
    {
        [$client, $secret, $owner, $grantToken, $product] = $this->bootCatalogFixture();

        $response = $this->signedIntegrationRequest(
            'GET',
            '/api/integration/v1/products?page=1&per_page=25',
            $client,
            $secret,
            $grantToken,
        );

        $response->assertOk()
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('meta.price_source', 'ResellerProductPricing::defaultCustomerUnitPrice')
            ->assertJsonPath('meta.stock_exposed', false)
            ->assertJsonPath('data.products.0.product_uuid', $product->uuid)
            ->assertJsonPath('data.products.0.variants.0.customer_unit_price', 2500)
            ->assertJsonPath('data.products.0.currency_code', 'LKR');

        $encoded = json_encode($response->json());
        $this->assertStringNotContainsString('company_commission', (string) $encoded);
        $this->assertStringNotContainsString('"cost"', (string) $encoded);
        $this->assertStringNotContainsString('available_qty', (string) $encoded);
        $this->assertStringNotContainsString('total_stock', (string) $encoded);
        $this->assertStringNotContainsString((string) $product->variants->first()->cost, (string) $encoded);
    }

    public function test_show_returns_single_eligible_product(): void
    {
        [$client, $secret, $owner, $grantToken, $product] = $this->bootCatalogFixture();

        $this->signedIntegrationRequest(
            'GET',
            '/api/integration/v1/products/'.$product->uuid,
            $client,
            $secret,
            $grantToken,
        )->assertOk()
            ->assertJsonPath('data.product_uuid', $product->uuid)
            ->assertJsonPath('data.variants.0.customer_unit_price', 2500);
    }

    public function test_revoked_grant_cannot_read_catalog(): void
    {
        [$client, $secret, $owner, $grantToken] = $this->bootCatalogFixture();

        $this->actingAs($owner)->postJson(route('integrations.sellora.revoke'))->assertOk();

        $this->signedIntegrationRequest(
            'GET',
            '/api/integration/v1/products',
            $client,
            $secret,
            $grantToken,
        )->assertStatus(403)->assertJsonPath('error.code', 'GRANT_REVOKED');
    }

    public function test_invalid_grant_is_rejected(): void
    {
        $created = $this->createSelloraClient();

        $this->signedIntegrationRequest(
            'GET',
            '/api/integration/v1/products',
            $created['client'],
            $created['secret'],
            'igt_'.str_repeat('0', 64),
        )->assertStatus(401)->assertJsonPath('error.code', 'GRANT_INVALID');
    }

    public function test_cross_company_grant_cannot_see_other_company_products(): void
    {
        [$clientA, $secretA, $ownerA, $grantA, $productA] = $this->bootCatalogFixture(productName: 'Alpha Widget');

        $ownerB = $this->makeIntegrationResellerOwner();
        $this->configureResellerCompany($ownerB->company, ['lk']);
        // Same integration client, different company grant — isolation is grant/company scoped.
        $grantB = $this->actingAs($ownerB)->postJson(route('integrations.sellora.connect'))
            ->assertCreated()
            ->json('data.grant_token');

        $supplierB = $this->makeSupplierUser('Supplier B');
        ResellerSupplierAssignment::query()->create([
            'reseller_id' => $ownerB->id,
            'supplier_id' => $supplierB->id,
        ]);
        $productB = $this->makeSellableProduct($supplierB, 'Beta Widget');

        $listA = $this->signedIntegrationRequest(
            'GET',
            '/api/integration/v1/products',
            $clientA,
            $secretA,
            $grantA,
        )->assertOk();

        $uuidsA = collect($listA->json('data.products'))->pluck('product_uuid')->all();
        $this->assertContains($productA->uuid, $uuidsA);
        $this->assertNotContains($productB->uuid, $uuidsA);

        $this->signedIntegrationRequest(
            'GET',
            '/api/integration/v1/products/'.$productB->uuid,
            $clientA,
            $secretA,
            $grantA,
        )->assertStatus(404);

        $listB = $this->signedIntegrationRequest(
            'GET',
            '/api/integration/v1/products',
            $clientA,
            $secretA,
            $grantB,
        )->assertOk();

        $uuidsB = collect($listB->json('data.products'))->pluck('product_uuid')->all();
        $this->assertContains($productB->uuid, $uuidsB);
        $this->assertNotContains($productA->uuid, $uuidsB);
    }

    public function test_unassigned_supplier_and_ineligible_products_are_excluded(): void
    {
        [$client, $secret, $owner, $grantToken, $assignedProduct] = $this->bootCatalogFixture();

        $unassignedSupplier = $this->makeSupplierUser('Unassigned Supplier');
        $this->makeSellableProduct($unassignedSupplier, 'Unassigned Product');

        $ineligible = $this->makeSellableProduct(
            $assignedProduct->supplier,
            'Inactive Product',
        );
        $ineligible->forceFill([
            'status' => ProductStatus::INACTIVE->value,
            'system_visible' => false,
        ])->save();

        $pending = $this->makeSellableProduct(
            $assignedProduct->supplier,
            'Pending Product',
        );
        $pending->forceFill([
            'approval_status' => ProductApprovalStatus::PENDING_REVIEW->value,
            'approved_at' => null,
            'pending_changes' => null,
        ])->save();

        $wrongMarket = $this->makeSellableProduct(
            $assignedProduct->supplier,
            'MY Market Product',
            marketCode: 'my',
        );

        $response = $this->signedIntegrationRequest(
            'GET',
            '/api/integration/v1/products',
            $client,
            $secret,
            $grantToken,
        )->assertOk();

        $uuids = collect($response->json('data.products'))->pluck('product_uuid')->all();
        $this->assertSame([$assignedProduct->uuid], $uuids);
        $this->assertNotContains($ineligible->uuid, $uuids);
        $this->assertNotContains($pending->uuid, $uuids);
        $this->assertNotContains($wrongMarket->uuid, $uuids);
    }

    public function test_unlocked_price_uses_suggested_min_default(): void
    {
        [$client, $secret, $owner, $grantToken, $product] = $this->bootCatalogFixture(
            priceLocked: false,
        );

        $this->signedIntegrationRequest(
            'GET',
            '/api/integration/v1/products/'.$product->uuid,
            $client,
            $secret,
            $grantToken,
        )->assertOk()
            ->assertJsonPath('data.price_locked', false)
            ->assertJsonPath('data.variants.0.customer_unit_price', 2000)
            ->assertJsonPath('data.variants.0.suggested_price_min', 2000)
            ->assertJsonPath('data.variants.0.suggested_price_max', 3000);
    }

    public function test_pagination_limits_and_invalid_parameters(): void
    {
        [$client, $secret, $owner, $grantToken, $product] = $this->bootCatalogFixture();
        $supplier = $product->supplier;

        for ($i = 0; $i < 3; $i++) {
            $this->makeSellableProduct($supplier, 'Extra Product '.$i);
        }

        $this->signedIntegrationRequest(
            'GET',
            '/api/integration/v1/products?per_page=2&page=1',
            $client,
            $secret,
            $grantToken,
        )->assertOk()
            ->assertJsonPath('meta.pagination.per_page', 2)
            ->assertJsonPath('meta.pagination.page', 1)
            ->assertJsonPath('meta.pagination.total', 4)
            ->assertJsonCount(2, 'data.products');

        $this->signedIntegrationRequest(
            'GET',
            '/api/integration/v1/products?per_page=99',
            $client,
            $secret,
            $grantToken,
        )->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_FAILED');

        $this->signedIntegrationRequest(
            'GET',
            '/api/integration/v1/products?updated_since=not-a-date',
            $client,
            $secret,
            $grantToken,
        )->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_caller_supplied_company_query_is_ignored(): void
    {
        [$client, $secret, $owner, $grantToken, $product] = $this->bootCatalogFixture();
        $other = $this->makeIntegrationResellerOwner();

        $this->signedIntegrationRequest(
            'GET',
            '/api/integration/v1/products?company_uuid='.$other->company->uuid,
            $client,
            $secret,
            $grantToken,
        )->assertOk()
            ->assertJsonPath('data.products.0.product_uuid', $product->uuid);
    }

    public function test_catalog_requires_service_and_grant_auth(): void
    {
        $this->getJson('/api/integration/v1/products')
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'SERVICE_UNAUTHORIZED');

        $created = $this->createSelloraClient();
        $this->signedIntegrationRequest(
            'GET',
            '/api/integration/v1/products',
            $created['client'],
            $created['secret'],
        )->assertStatus(401)->assertJsonPath('error.code', 'GRANT_INVALID');
    }

    public function test_new_grants_include_catalog_read_scope(): void
    {
        $this->createSelloraClient();
        $owner = $this->makeIntegrationResellerOwner();

        $grantUuid = $this->actingAs($owner)->postJson(route('integrations.sellora.connect'))
            ->assertCreated()
            ->json('data.grant_uuid');

        $scopes = IntegrationGrant::query()->where('uuid', $grantUuid)->value('scopes');
        $this->assertContains('catalog:read', $scopes);
        $this->assertSame(SelloraGrantService::DEFAULT_SCOPES, $scopes);
    }

    /**
     * @return array{0: \Feeder\Core\Models\IntegrationClient, 1: string, 2: User, 3: string, 4: Product}
     */
    private function bootCatalogFixture(
        string $productName = 'Catalog Product',
        bool $priceLocked = true,
    ): array {
        $created = $this->createSelloraClient();
        $owner = $this->makeIntegrationResellerOwner();
        $this->configureResellerCompany($owner->company, ['lk']);

        $supplier = $this->makeSupplierUser('Assigned Supplier');
        ResellerSupplierAssignment::query()->create([
            'reseller_id' => $owner->id,
            'supplier_id' => $supplier->id,
        ]);

        $product = $this->makeSellableProduct($supplier, $productName, priceLocked: $priceLocked);

        $grantToken = $this->actingAs($owner)->postJson(route('integrations.sellora.connect'))
            ->assertCreated()
            ->json('data.grant_token');

        return [$created['client'], $created['secret'], $owner, $grantToken, $product];
    }

    private function makeSupplierUser(
        string $companyName,
        SupplierType $supplierType = SupplierType::STANDARD,
        string $marketCode = 'lk',
    ): User {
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
            'supplier_type' => $supplierType,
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
        $this->configureSupplierCompany($company, $marketCode);

        return $user->fresh('company');
    }

    private function makeSellableProduct(
        User $supplier,
        string $productName,
        bool $priceLocked = true,
        string $marketCode = 'lk',
    ): Product {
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
            'market_id' => $this->marketByCode($marketCode)->id,
            'name' => $productName,
            'slug' => Str::slug($productName).'-'.Str::lower(Str::random(6)),
            'status' => ProductStatus::ACTIVE,
            'approval_status' => ProductApprovalStatus::APPROVED,
            'approved_at' => now(),
            'system_visible' => true,
            'web_visible' => true,
            'price_locked' => $priceLocked,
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
            'suggested_price_min' => $priceLocked ? null : 2000,
            'suggested_price_max' => $priceLocked ? null : 3000,
            'weight' => 0.500,
            'company_commission' => 150,
            'sort_order' => 0,
            'is_active' => true,
            'created_by' => $supplier->id,
            'updated_by' => $supplier->id,
        ]);

        return $product->fresh(['variants', 'supplier', 'market.currency', 'descriptions']);
    }
}
