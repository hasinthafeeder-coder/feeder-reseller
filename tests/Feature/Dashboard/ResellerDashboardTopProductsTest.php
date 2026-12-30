<?php

namespace Tests\Feature\Dashboard;

use App\Services\Dashboard\ResellerDashboardCallCenterOverviewService;
use App\Services\Dashboard\ResellerDashboardCourierPerformanceService;
use App\Services\Dashboard\ResellerDashboardIntroducerBonusService;
use App\Services\Dashboard\ResellerDashboardIntroducerBonusTargetService;
use App\Services\Dashboard\ResellerDashboardMyTeamService;
use App\Services\Dashboard\ResellerDashboardOrdersOverviewService;
use App\Services\Dashboard\ResellerDashboardProductActivityService;
use App\Services\Dashboard\ResellerDashboardSalesSummaryService;
use App\Services\Dashboard\ResellerDashboardSellersLeaderboardService;
use App\Services\Dashboard\ResellerDashboardTopProductsService;
use App\Services\Dashboard\ResellerDashboardTotalSalesService;
use Feeder\Core\Authorization\Menu\Menu;
use Feeder\Core\Authorization\Services\MenuService;
use Feeder\Core\Authorization\Services\PermissionService;
use Feeder\Core\Models\Company;
use Feeder\Core\Models\User;
use Feeder\Core\Services\Order\CallCenterAgentEligibilityService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ResellerDashboardTopProductsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
        ]);
        DB::purge('sqlite');

        Schema::create('companies', function (Blueprint $table): void {
            $table->id();
            $table->softDeletes();
        });
        Schema::create('currencies', function (Blueprint $table): void {
            $table->id();
            $table->string('iso_code');
            $table->integer('decimal_places')->default(2);
            $table->softDeletes();
        });
        Schema::create('markets', function (Blueprint $table): void {
            $table->id();
            $table->string('code');
            $table->unsignedBigInteger('currency_id');
            $table->boolean('is_active');
            $table->softDeletes();
        });
        Schema::create('reseller_market_access', function (Blueprint $table): void {
            $table->id();
            $table->string('uuid')->nullable();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('market_id');
            $table->unsignedBigInteger('granted_by')->nullable();
            $table->timestamps();
        });
        Schema::create('reseller_supplier_assignments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('reseller_id');
            $table->unsignedBigInteger('supplier_id');
        });
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->string('uuid');
            $table->unsignedBigInteger('supplier_id');
            $table->unsignedBigInteger('market_id');
            $table->string('name');
            $table->string('status');
            $table->boolean('system_visible');
            $table->string('approval_status')->nullable();
            $table->text('pending_changes')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->softDeletes();
        });
        Schema::create('files', function (Blueprint $table): void {
            $table->id();
            $table->string('uuid');
            $table->softDeletes();
        });
        Schema::create('product_images', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('file_id');
            $table->integer('sort_order');
            $table->boolean('is_primary');
        });
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('reseller_company_id');
            $table->unsignedBigInteger('market_id');
            $table->unsignedBigInteger('currency_id');
            $table->string('currency_code_snapshot');
            $table->string('status');
            $table->timestamp('returned_at')->nullable();
            $table->boolean('after_hours')->default(false);
            $table->boolean('duplicate_warning_overridden')->default(false);
        });
        Schema::create('order_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('product_id');
            $table->integer('quantity');
            $table->decimal('line_selling_total', 15, 2);
        });
        Schema::create('shipments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('courier_service_id');
            $table->string('tracking_number')->nullable();
        });
        Schema::create('courier_receipt_imports', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('courier_service_id');
            $table->string('status');
            $table->timestamp('confirmed_at')->nullable();
        });
        Schema::create('courier_receipt_import_rows', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('courier_receipt_import_id');
            $table->unsignedBigInteger('matched_order_id');
            $table->unsignedBigInteger('matched_shipment_id');
            $table->string('normalized_tracking_number')->nullable();
            $table->string('match_result');
        });
        DB::table('companies')->insert([['id' => 1], ['id' => 2]]);
        DB::table('currencies')->insert(['id' => 1, 'iso_code' => 'LKR']);
        DB::table('markets')->insert(['id' => 1, 'code' => 'lk', 'currency_id' => 1, 'is_active' => true]);
        DB::table('reseller_market_access')->insert([
            ['company_id' => 1, 'market_id' => 1],
            ['company_id' => 2, 'market_id' => 1],
        ]);
        DB::table('reseller_supplier_assignments')->insert([
            ['reseller_id' => 101, 'supplier_id' => 11],
            ['reseller_id' => 202, 'supplier_id' => 22],
            ['reseller_id' => 202, 'supplier_id' => 11],
        ]);
    }

    public function test_only_assigned_sellable_products_with_confirmed_consistent_sales_are_ranked_once(): void
    {
        $this->product(1, 11, 'First');
        $this->product(2, 11, 'Second');
        $this->product(3, 22, 'Unassigned');
        $this->product(4, 11, 'Hidden', ['system_visible' => false]);
        $first = $this->order(1, 3, '450.00');
        $this->evidence($first, ['tracking' => " \tABC-1 ", 'normalized' => ' ABC-1 ']);
        $this->evidence($first);
        DB::table('order_items')->insert(['order_id' => $first, 'product_id' => 1, 'quantity' => 2, 'line_selling_total' => '200.00']);
        $this->evidence($this->order(2, 4, '400.00'));
        $this->evidence($this->order(3, 100, '10000.00'));
        $this->evidence($this->order(4, 100, '10000.00'));
        $this->evidence($this->order(1, 100, '10000.00', ['reseller_company_id' => 2]));
        foreach (['PENDING', 'CANCELLED', 'DISPATCHED'] as $status) {
            $this->evidence($this->order(1, 100, '10000.00', ['status' => $status]));
        }
        $this->order(1, 100, '10000.00');
        $this->evidence($this->order(1, 100, '10000.00'), ['import_status' => 'PREVIEWED']);
        $this->evidence($this->order(1, 100, '10000.00'), ['match' => 'AMBIGUOUS']);
        $this->evidence($this->order(1, 100, '10000.00'), ['normalized' => 'different']);
        $this->evidence($this->order(1, 100, '10000.00'), ['courier' => 2]);

        $rows = $this->rows(1, 101);
        $this->assertSame(['First', 'Second'], array_map(fn ($row) => $row['product']->name, $rows));
        $this->assertSame(5, $rows[0]['delivered']);
        $this->assertSame('LKR 650.00', $rows[0]['revenue']);
        $this->assertSame(4, $rows[1]['delivered']);

        $other = $this->rows(2, 202);
        $this->assertCount(1, $other);
        $this->assertSame('First', $other[0]['product']->name);
        $this->assertSame(100, $other[0]['delivered']);
    }

    public function test_date_range_uses_colombo_confirmation_dates_and_return_outcome_rules(): void
    {
        $this->product(1, 11, 'First');
        $this->product(2, 11, 'Second');
        $this->evidence($this->order(1, 2, '200.00'), ['confirmed_at' => '2025-01-31 18:30:00']);
        $this->evidence($this->order(2, 4, '400.00'), ['confirmed_at' => '2025-02-28 18:29:59']);
        $this->evidence($this->order(1, 20, '2000.00'), ['confirmed_at' => '2025-02-28 18:30:00']);
        $this->order(1, 1, '100.00', ['status' => 'RETURNED', 'returned_at' => '2025-02-01 10:00:00']);
        $this->order(1, 3, '300.00', ['status' => 'RETURNED', 'returned_at' => '2025-02-01 10:00:00', 'after_hours' => true]);
        $this->order(1, 20, '2000.00', ['status' => 'RETURNED', 'returned_at' => null]);

        $february = $this->rows(1, 101, ['top_start' => '2025-02-01', 'top_end' => '2025-02-28']);
        $this->assertSame(['Second', 'First'], array_map(fn ($row) => $row['product']->name, $february));
        $this->assertSame(2, $february[1]['delivered']);
        $this->assertSame(4, $february[1]['returned']);
        $this->assertSame(66.7, $february[1]['success_rate']);
        $march = $this->rows(1, 101, ['top_start' => '2025-03-01', 'top_end' => '2025-03-01']);
        $this->assertCount(1, $march);
        $this->assertSame(20, $march[0]['delivered']);
        $this->assertSame('LKR 2,000.00', $march[0]['revenue']);
    }

    public function test_empty_search_pagination_and_conflicting_evidence_states(): void
    {
        $this->assertSame([], $this->rows(1, 101));
        for ($i = 1; $i <= 7; $i++) {
            $this->product($i, 11, 'Product '.$i);
            $this->evidence($this->order($i, $i, '10.00'));
        }
        $this->assertCount(6, $this->rows(1, 101));
        $this->assertSame('Product 1', $this->rows(1, 101, ['top_page' => 2])[0]['product']->name);
        $this->assertSame('Product 3', $this->rows(1, 101, ['top_search' => 'Product 3'])[0]['product']->name);
        $id = $this->order(1, 1, '10.00');
        $this->evidence($id, ['confirmed_at' => '2025-01-01 10:00:00']);
        $this->evidence($id, ['confirmed_at' => '2025-01-02 10:00:00']);
        $result = app(ResellerDashboardTopProductsService::class)->for($this->actor(1, 101), []);
        $this->assertNull($result['products']);
        $this->assertStringContainsString('conflicting dates', $result['message']);
    }

    public function test_delivery_evidence_is_loaded_in_chunks_not_per_order(): void
    {
        $this->product(1, 11, 'Product');
        for ($i = 0; $i < 501; $i++) {
            $this->evidence($this->order(1, 1, '1.00'));
        }
        $actor = $this->actor(1, 101);
        DB::connection()->enableQueryLog();
        $result = app(ResellerDashboardTopProductsService::class)->for($actor, []);
        $count = count(DB::getQueryLog());
        DB::connection()->disableQueryLog();

        $this->assertSame(501, $result['products']->items()[0]['delivered']);
        $this->assertLessThan(25, $count);
    }

    public function test_dashboard_renders_actual_product_image_link_and_metrics(): void
    {
        $this->product(1, 11, 'Real Product');
        DB::table('files')->insert(['id' => 1, 'uuid' => 'FILEUUID']);
        DB::table('product_images')->insert(['product_id' => 1, 'file_id' => 1, 'sort_order' => 0, 'is_primary' => true]);
        $this->evidence($this->order(1, 3, '123.45'));
        $actor = $this->actor(1, 101);
        $this->actingAs($actor);
        $this->mock(MenuService::class)->shouldReceive('getForUser')->andReturn(new Menu);
        $this->mock(PermissionService::class)->shouldReceive('hasPermission')->andReturn(false);
        $html = view('pages.main.dashboard', [
            'topProducts' => app(ResellerDashboardTopProductsService::class)->for($actor, []),
            'topProductFilters' => [],
            'salesSummary' => ['cod' => 'LKR 0.00', 'company_earnings' => 'LKR 0.00'],
            'courierPerformance' => ['reason' => 'forbidden'],
        ])->render();
        $section = strstr($html, 'Top Selling Products');
        $section = strstr($section, 'Call Centers', true);
        $this->assertStringContainsString('Real Product', $section);
        $this->assertStringContainsString('LKR 123.45', $section);
        $this->assertStringContainsString('3 Items Sold', $section);
        $this->assertStringContainsString(route('products.show', ['product' => 'product-1']), $section);
        $this->assertStringContainsString(route('files.view', 'FILEUUID'), $section);
        $this->assertStringNotContainsString('Smart Watch', $section);
    }

    public function test_dashboard_filter_updates_results_and_rejects_reversed_dates(): void
    {
        $this->product(1, 11, 'February product');
        $this->product(2, 11, 'March product');
        $this->evidence($this->order(1, 2, '200.00'), ['confirmed_at' => '2025-02-02 10:00:00']);
        $this->evidence($this->order(2, 4, '400.00'), ['confirmed_at' => '2025-03-02 10:00:00']);
        $this->actingAs($this->actor(1, 101));
        $this->withoutMiddleware();
        $this->mock(MenuService::class)->shouldReceive('getForUser')->andReturn(new Menu);
        $this->mock(PermissionService::class)->shouldReceive('hasPermission')
            ->andReturnUsing(fn ($user, $permission) => $permission === 'products.view');
        $this->mock(CallCenterAgentEligibilityService::class)->shouldReceive('isEligible')->andReturn(false);
        $this->mock(ResellerDashboardOrdersOverviewService::class)->shouldReceive('countsFor')->andReturn([]);
        $this->mock(ResellerDashboardCallCenterOverviewService::class)->shouldReceive('countsFor')->andReturn([]);
        $sales = $this->mock(ResellerDashboardTotalSalesService::class);
        $sales->shouldReceive('chartFor')->andReturn(['year' => 2025, 'market' => [], 'years' => [], 'months' => []]);
        $sales->shouldReceive('marketsFor')->andReturn([]);
        $this->mock(ResellerDashboardSalesSummaryService::class)->shouldReceive('summaryFor')
            ->andReturn(['cod' => 'LKR 0.00', 'company_earnings' => 'LKR 0.00']);
        $this->mock(ResellerDashboardMyTeamService::class)->shouldReceive('summaryFor')
            ->andReturn(['team_members' => 0, 'active_members' => 0, 'inactive_members' => 0, 'referral_link' => null]);
        $this->mock(ResellerDashboardIntroducerBonusService::class)->shouldReceive('summaryFor')
            ->andReturn(['amount' => 'LKR 0.00', 'orders' => 0, 'notice' => '']);
        $this->mock(ResellerDashboardIntroducerBonusTargetService::class)->shouldReceive('progressFor')->andReturn([]);
        $this->mock(ResellerDashboardCourierPerformanceService::class)->shouldReceive('dashboardSummaryFor')
            ->andReturn(['reason' => 'forbidden']);
        $this->mock(ResellerDashboardSellersLeaderboardService::class)->shouldReceive('canView')->andReturn(false);
        $this->mock(\App\Services\Dashboard\ResellerDashboardCallCentersService::class)->shouldReceive('for')
            ->andReturn(['rows' => null, 'message' => 'Call centers are unavailable.']);
        $this->mock(ResellerDashboardProductActivityService::class)->shouldReceive('arrivalsFor')
            ->andReturn(['count' => 0, 'products' => collect()]);

        $february = $this->get(route('dashboard', ['top_start' => '2025-02-01', 'top_end' => '2025-02-28']));
        $february->assertOk()->assertSee('February product')->assertDontSee('March product')->assertSee('LKR 200.00');
        $march = $this->get(route('dashboard', ['top_start' => '2025-03-01', 'top_end' => '2025-03-31']));
        $march->assertOk()->assertSee('March product')->assertDontSee('February product')->assertSee('LKR 400.00');
        $invalid = $this->get(route('dashboard', ['top_start' => '2025-03-01', 'top_end' => '2025-02-01']));
        $invalid->assertOk()->assertSee('must be a date after or equal to')->assertDontSee('February product');
        $empty = $this->get(route('dashboard', ['top_start' => '2024-01-01', 'top_end' => '2024-01-31']));
        $empty->assertOk()->assertSee('No eligible product sales for this period.');
    }

    private function actor(int $company, int $user): User
    {
        $actor = new User(['id' => $user, 'company_id' => $company]);
        $actor->setRelation('company', Company::query()->findOrFail($company));

        return $actor;
    }

    private function product(int $id, int $supplier, string $name, array $attributes = []): void
    {
        DB::table('products')->insert(array_merge([
            'id' => $id,
            'uuid' => 'product-'.$id,
            'supplier_id' => $supplier,
            'market_id' => 1,
            'name' => $name,
            'status' => 'ACTIVE',
            'system_visible' => true,
            'approval_status' => 'APPROVED',
        ], $attributes));
    }

    private function order(int $product, int $quantity, string $amount, array $attributes = []): int
    {
        $id = DB::table('orders')->insertGetId(array_merge([
            'reseller_company_id' => 1,
            'market_id' => 1,
            'currency_id' => 1,
            'currency_code_snapshot' => 'LKR',
            'status' => 'DELIVERED',
        ], $attributes));
        DB::table('order_items')->insert([
            'order_id' => $id,
            'product_id' => $product,
            'quantity' => $quantity,
            'line_selling_total' => $amount,
        ]);

        return $id;
    }

    private function evidence(int $order, array $attributes = []): void
    {
        $shipment = DB::table('shipments')->where('order_id', $order)->value('id');
        if ($shipment === null) {
            $shipment = DB::table('shipments')->insertGetId([
                'order_id' => $order,
                'courier_service_id' => 1,
                'tracking_number' => $attributes['tracking'] ?? 'ABC-1',
            ]);
        }
        $import = DB::table('courier_receipt_imports')->insertGetId([
            'courier_service_id' => $attributes['courier'] ?? 1,
            'status' => $attributes['import_status'] ?? 'CONFIRMED',
            'confirmed_at' => $attributes['confirmed_at'] ?? '2025-01-01 10:00:00',
        ]);
        DB::table('courier_receipt_import_rows')->insert([
            'courier_receipt_import_id' => $import,
            'matched_order_id' => $order,
            'matched_shipment_id' => $shipment,
            'normalized_tracking_number' => $attributes['normalized'] ?? 'ABC-1',
            'match_result' => $attributes['match'] ?? 'MATCHED',
        ]);
    }

    private function rows(int $company, int $user, array $filters = []): array
    {
        return app(ResellerDashboardTopProductsService::class)->for($this->actor($company, $user), $filters)['products']->items();
    }
}
