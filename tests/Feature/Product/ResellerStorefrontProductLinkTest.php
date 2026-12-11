<?php

namespace Tests\Feature\Product;

use App\Models\User;
use Feeder\Core\Enums\CompanyStatus;
use Feeder\Core\Enums\PortalCode;
use Feeder\Core\Enums\ProductStatus;
use Feeder\Core\Enums\SupplierType;
use Feeder\Core\Enums\UserStatus;
use Feeder\Core\Enums\UserType;
use Feeder\Core\Models\Company;
use Feeder\Core\Models\Permission;
use Feeder\Core\Models\Portal;
use Feeder\Core\Models\Product;
use Feeder\Core\Models\ProductCategory;
use Feeder\Core\Models\ProductDescription;
use Feeder\Core\Models\ProductVariant;
use Feeder\Core\Models\ResellerSupplierAssignment;
use Feeder\Core\Models\Role;
use Feeder\Core\Models\StorefrontProductLink;
use Feeder\Core\Services\GoodsReceivedNoteService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\SetsUpMarketData;
use Tests\Support\UsesMysqlTestDatabase;
use Tests\TestCase;

class ResellerStorefrontProductLinkTest extends TestCase
{
    use SetsUpMarketData;
    use UsesMysqlTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpMysqlTestDatabase();
        $this->seedMarketLookups();
        $this->ensureStorefrontSchema();

        config([
            'feeder.storefront.public_url' => 'https://store.example.com',
        ]);
    }

    protected function tearDown(): void
    {
        $this->tearDownMysqlTestDatabase();

        parent::tearDown();
    }

    public function test_generate_link_creates_and_returns_public_url(): void
    {
        $reseller = $this->makeResellerUser();
        $supplier = $this->makeSupplierUser('Supplier A');
        $this->assignSupplier($reseller, $supplier);
        $product = $this->makeProduct($supplier, $this->makeCategory('Electronics'), 'Link Product');

        $response = $this->actingAs($reseller)
            ->postJson(route('products.storefront-link.generate', $product));

        $response->assertOk()
            ->assertJsonPath('created', true);

        $token = $response->json('token');
        $this->assertSame(8, strlen((string) $token));
        $this->assertSame('https://store.example.com/'.$token, $response->json('url'));

        $this->assertDatabaseHas('storefront_product_links', [
            'reseller_id' => $reseller->id,
            'product_id' => $product->id,
            'token' => $token,
        ]);
    }

    public function test_repeated_generate_returns_same_link(): void
    {
        $reseller = $this->makeResellerUser();
        $supplier = $this->makeSupplierUser('Supplier A');
        $this->assignSupplier($reseller, $supplier);
        $product = $this->makeProduct($supplier, $this->makeCategory('Electronics'), 'Link Product');

        $first = $this->actingAs($reseller)
            ->postJson(route('products.storefront-link.generate', $product))
            ->assertOk()
            ->json();

        $second = $this->actingAs($reseller)
            ->postJson(route('products.storefront-link.generate', $product))
            ->assertOk()
            ->json();

        $this->assertSame($first['token'], $second['token']);
        $this->assertSame($first['url'], $second['url']);
        $this->assertFalse($second['created']);
        $this->assertSame(1, StorefrontProductLink::query()
            ->where('reseller_id', $reseller->id)
            ->where('product_id', $product->id)
            ->count());
    }

    public function test_unauthorized_reseller_cannot_generate_link(): void
    {
        $reseller = $this->makeResellerUser();
        $other = $this->makeResellerUser();
        $supplier = $this->makeSupplierUser('Supplier A');
        $this->assignSupplier($reseller, $supplier);
        $product = $this->makeProduct($supplier, $this->makeCategory('Electronics'), 'Hidden Link Product');

        $this->actingAs($other)
            ->postJson(route('products.storefront-link.generate', $product))
            ->assertNotFound();
    }

    public function test_web_visible_off_rejects_generation(): void
    {
        $reseller = $this->makeResellerUser();
        $supplier = $this->makeSupplierUser('Supplier A');
        $this->assignSupplier($reseller, $supplier);
        $product = $this->makeProduct($supplier, $this->makeCategory('Electronics'), 'Not Web Visible');
        $product->forceFill(['web_visible' => false])->save();

        $this->actingAs($reseller)
            ->postJson(route('products.storefront-link.generate', $product))
            ->assertStatus(422);
    }

    public function test_details_page_shows_existing_link_and_copy_control(): void
    {
        $reseller = $this->makeResellerUser();
        $supplier = $this->makeSupplierUser('Supplier A');
        $this->assignSupplier($reseller, $supplier);
        $product = $this->makeProduct($supplier, $this->makeCategory('Electronics'), 'Copy Link Product');

        $this->actingAs($reseller)
            ->postJson(route('products.storefront-link.generate', $product))
            ->assertOk();

        $link = StorefrontProductLink::query()
            ->where('reseller_id', $reseller->id)
            ->where('product_id', $product->id)
            ->firstOrFail();

        $this->actingAs($reseller)
            ->get(route('products.details', $product))
            ->assertOk()
            ->assertSee('Storefront Link')
            ->assertSee('https://store.example.com/'.$link->token, false)
            ->assertSee('Generate Link')
            ->assertSee('Copy Link')
            ->assertSee('id="storefrontLinkHeaderCopyBtn"', false)
            ->assertSee('data-storefront-copy', false);
    }

    public function test_unlocked_generate_requires_selling_price_in_suggested_range(): void
    {
        $reseller = $this->makeResellerUser();
        $supplier = $this->makeSupplierUser('Supplier A');
        $this->assignSupplier($reseller, $supplier);
        $product = $this->makeProduct(
            $supplier,
            $this->makeCategory('Electronics'),
            'Unlocked Link Product',
            priceLocked: false,
        );

        $this->actingAs($reseller)
            ->postJson(route('products.storefront-link.generate', $product))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['selected_selling_price']);

        $this->actingAs($reseller)
            ->postJson(route('products.storefront-link.generate', $product), [
                'selected_selling_price' => 1500,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['selected_selling_price']);

        $response = $this->actingAs($reseller)
            ->postJson(route('products.storefront-link.generate', $product), [
                'selected_selling_price' => 2750,
            ])
            ->assertOk();

        $this->assertSame(2750.0, (float) $response->json('selected_selling_price'));
        $this->assertDatabaseHas('storefront_product_links', [
            'reseller_id' => $reseller->id,
            'product_id' => $product->id,
            'selected_selling_price' => 2750.00,
        ]);
    }

    public function test_unlocked_repeated_generate_does_not_overwrite_saved_price(): void
    {
        $reseller = $this->makeResellerUser();
        $supplier = $this->makeSupplierUser('Supplier A');
        $this->assignSupplier($reseller, $supplier);
        $product = $this->makeProduct(
            $supplier,
            $this->makeCategory('Electronics'),
            'Unlocked Stable Price',
            priceLocked: false,
        );

        $this->actingAs($reseller)
            ->postJson(route('products.storefront-link.generate', $product), [
                'selected_selling_price' => 2600,
            ])
            ->assertOk();

        $second = $this->actingAs($reseller)
            ->postJson(route('products.storefront-link.generate', $product), [
                'selected_selling_price' => 2900,
            ])
            ->assertOk()
            ->json();

        $this->assertFalse($second['created']);
        $this->assertSame(2600.0, (float) $second['selected_selling_price']);
        $this->assertDatabaseHas('storefront_product_links', [
            'reseller_id' => $reseller->id,
            'product_id' => $product->id,
            'selected_selling_price' => 2600.00,
        ]);
    }

    public function test_unlocked_update_price_is_explicit_and_validated(): void
    {
        $reseller = $this->makeResellerUser();
        $supplier = $this->makeSupplierUser('Supplier A');
        $this->assignSupplier($reseller, $supplier);
        $product = $this->makeProduct(
            $supplier,
            $this->makeCategory('Electronics'),
            'Unlocked Update Price',
            priceLocked: false,
        );

        $this->actingAs($reseller)
            ->postJson(route('products.storefront-link.generate', $product), [
                'selected_selling_price' => 2500,
            ])
            ->assertOk();

        $this->actingAs($reseller)
            ->postJson(route('products.storefront-link.price.update', $product), [
                'selected_selling_price' => 1500,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['selected_selling_price']);

        $this->actingAs($reseller)
            ->postJson(route('products.storefront-link.price.update', $product), [
                'selected_selling_price' => 2850,
            ])
            ->assertOk()
            ->assertJsonPath('selected_selling_price', 2850);

        $this->assertDatabaseHas('storefront_product_links', [
            'reseller_id' => $reseller->id,
            'product_id' => $product->id,
            'selected_selling_price' => 2850.00,
        ]);
    }

    private function ensureStorefrontSchema(): void
    {
        if (! Schema::hasTable('storefront_product_links')) {
            $migration = require base_path('../dropshipping-db/database/migrations/2026_11_17_160000_create_storefront_product_links_table.php');
            $migration->up();
        }

        if (! Schema::hasColumn('storefront_product_links', 'selected_selling_price')) {
            $migration = require base_path('../dropshipping-db/database/migrations/2026_11_18_120000_add_selected_selling_price_to_storefront_product_links_table.php');
            $migration->up();
        }
    }

    private function makeResellerUser(array $marketCodes = ['lk']): User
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
            'email' => $company->email,
            'phone' => $company->phone,
            'password' => Hash::make('password'),
            'user_type' => UserType::OWNER->value,
            'status' => UserStatus::ACTIVE->value,
            'phone_verified_at' => now(),
        ]);

        $company->forceFill(['owner_user_id' => $user->id])->save();
        $this->configureResellerCompany($company, $marketCodes);

        $role = $this->ensureResellerOwnerRole($portal);
        $user->forceFill(['role_id' => $role->id])->save();

        return $user->fresh(['company', 'role']);
    }

    private function ensureResellerOwnerRole(Portal $portal): Role
    {
        $permission = Permission::query()->firstOrCreate(
            [
                'portal_id' => $portal->id,
                'slug' => 'products.view',
            ],
            [
                'uuid' => (string) Str::uuid(),
                'module' => 'Products',
                'group' => 'Products',
                'name' => 'View Products',
                'description' => null,
                'sort_order' => 10,
            ]
        );

        $role = Role::query()->firstOrCreate(
            [
                'portal_id' => $portal->id,
                'slug' => 'owner',
            ],
            [
                'uuid' => (string) Str::uuid(),
                'company_id' => null,
                'name' => 'Owner',
                'description' => 'Owner',
                'is_system' => true,
            ]
        );

        $role->permissions()->syncWithoutDetaching([$permission->id]);

        return $role;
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

    private function assignSupplier(User $reseller, User $supplier): void
    {
        ResellerSupplierAssignment::query()->create([
            'reseller_id' => $reseller->id,
            'supplier_id' => $supplier->id,
        ]);
    }

    private function makeCategory(string $name): ProductCategory
    {
        return ProductCategory::query()->create([
            'id' => (string) Str::uuid(),
            'parent_id' => null,
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'sort_order' => 1,
            'is_active' => true,
        ]);
    }

    private function makeProduct(
        User $supplier,
        ProductCategory $category,
        string $productName,
        bool $priceLocked = true,
    ): Product {
        $product = Product::query()->create([
            'uuid' => (string) Str::uuid(),
            'supplier_id' => $supplier->id,
            'category_id' => $category->id,
            'market_id' => $this->marketByCode('lk')->id,
            'name' => $productName,
            'slug' => Str::slug($productName).'-'.Str::lower(Str::random(6)),
            'status' => ProductStatus::ACTIVE,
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

        $variant = ProductVariant::query()->create([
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
                'received_quantity' => 10,
                'damaged_quantity' => 0,
                'unit_cost' => '1000',
            ]]
        );

        return $product->fresh(['variants', 'supplier.company', 'market.currency', 'descriptions']);
    }
}
