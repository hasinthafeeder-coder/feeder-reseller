<?php

namespace Tests\Feature\Dashboard;

use App\Services\Dashboard\ResellerDashboardCallCenterOverviewService;
use App\Services\Dashboard\ResellerDashboardCourierPerformanceService;
use App\Services\Dashboard\ResellerDashboardIntroducerBonusTargetService;
use App\Services\Dashboard\ResellerDashboardMyTeamService;
use App\Services\Dashboard\ResellerDashboardOrdersOverviewService;
use App\Services\Dashboard\ResellerDashboardProductActivityService;
use App\Services\Dashboard\ResellerDashboardSellersLeaderboardService;
use App\Services\Dashboard\ResellerDashboardTotalSalesService;
use Carbon\Carbon;
use Feeder\Core\Authorization\Menu\Menu;
use Feeder\Core\Authorization\Services\MenuService;
use Feeder\Core\Authorization\Services\PermissionService;
use Feeder\Core\Models\User;
use Feeder\Core\Services\Order\CallCenterAgentEligibilityService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class ResellerDashboardProductActivityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (! in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('SQLite is required for isolated product activity tests.');
        }

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.url' => null]);
        DB::purge('sqlite');
        $this->createSchema();
        Carbon::setTestNow('2026-03-15 12:00:00 UTC');
        DB::table('companies')->insert(['id' => 1, 'status' => 'ACTIVE']);
        DB::table('users')->insert(['id' => 1, 'company_id' => 1, 'status' => 'ACTIVE']);
        DB::table('markets')->insert([['id' => 1], ['id' => 2]]);
        DB::table('reseller_market_access')->insert(['company_id' => 1, 'market_id' => 1]);
        DB::table('reseller_supplier_assignments')->insert(['reseller_id' => 1, 'supplier_id' => 10]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_arrivals_use_catalog_access_and_rolling_publication_or_creation_time(): void
    {
        for ($id = 1; $id <= 6; $id++) {
            $this->product($id, ['created_at' => '2026-03-01 12:00:0'.$id]);
        }
        $this->product(7, ['created_at' => '2026-02-13 12:00:00']);
        $this->product(8, ['created_at' => '2026-02-13 11:59:59', 'updated_at' => '2026-03-15 12:00:00']);
        $this->product(9, ['created_at' => '2025-01-01 00:00:00', 'published_at' => '2026-03-10 00:00:00']);
        $this->product(10, ['created_at' => '2026-03-01 00:00:00', 'published_at' => '2026-02-01 00:00:00']);
        $this->product(11, ['created_at' => '2026-03-15 12:00:01']);
        $this->product(12, ['supplier_id' => 20]);
        $this->product(13, ['market_id' => 2]);
        $this->product(14, ['system_visible' => false]);
        $this->product(15, ['status' => 'DRAFT']);
        $this->product(16, ['approval_status' => 'REJECTED']);
        $this->product(17, ['deleted_at' => '2026-03-01 00:00:00']);

        $result = app(ResellerDashboardProductActivityService::class)->arrivalsFor(User::findOrFail(1));

        $this->assertSame(8, $result['count']);
        $this->assertSame([9, 6, 5, 4, 3], $result['products']->pluck('id')->all());

        DB::table('reseller_market_access')->delete();
        $this->assertSame(0, app(ResellerDashboardProductActivityService::class)->arrivalsFor(User::findOrFail(1))['count']);
    }

    public function test_dashboard_renders_images_links_fallback_empty_and_permission_states(): void
    {
        $this->product(1, ['created_at' => '2026-03-10 00:00:00']);
        $this->product(2, ['created_at' => '2026-03-09 00:00:00']);
        for ($id = 3; $id <= 7; $id++) {
            $this->product($id);
        }
        DB::table('files')->insert(['id' => 1, 'uuid' => 'IMAGE123456']);
        DB::table('product_images')->insert(['product_id' => 1, 'file_id' => 1, 'sort_order' => 0, 'is_primary' => true]);
        $actor = User::findOrFail(1);
        $this->mockDashboard(true);

        $response = $this->actingAs($actor)->get(route('dashboard'))->assertOk();
        $response->assertSee(route('products.show', ['product' => 'product-1']), false)
            ->assertSee(route('products.show', ['product' => 'product-2']), false)
            ->assertSee(route('files.thumbnail', ['uuid' => 'IMAGE123456', 'size' => 'md']), false)
            ->assertSee(asset('assets/images/product6.png'), false)
            ->assertSee('onerror="this.onerror=null;this.src=', false)
            ->assertSee('>7</h2>', false)
            ->assertSee('>+2</span>', false)
            ->assertDontSee(route('products.show', ['product' => 'product-3']), false)
            ->assertSee('Stock update history unavailable')
            ->assertDontSee('user12.jpg');
        $this->assertSame(
            'files.thumbnail',
            Route::getRoutes()->match(Request::create(route('files.thumbnail', ['uuid' => 'IMAGE123456', 'size' => 'md'])))->getName()
        );

        DB::table('products')->delete();
        $this->actingAs($actor)->get(route('dashboard'))->assertOk()
            ->assertSee('No new arrivals in the last 30 days');

        $this->product(3);
        $this->mockDashboard(false);
        $this->actingAs($actor)->get(route('dashboard'))->assertOk()
            ->assertSee('Product access unavailable')
            ->assertDontSee(route('products.show', ['product' => 'product-3']), false);
    }

    private function product(int $id, array $attributes = []): void
    {
        DB::table('products')->insert(array_merge([
            'id' => $id, 'uuid' => 'product-'.$id, 'name' => 'Product '.$id,
            'supplier_id' => 10, 'market_id' => 1, 'status' => 'ACTIVE',
            'system_visible' => true, 'approval_status' => null, 'pending_changes' => null,
            'approved_at' => null, 'published_at' => null, 'created_at' => '2026-03-01 00:00:00',
            'updated_at' => '2026-03-01 00:00:00', 'deleted_at' => null,
        ], $attributes));
    }

    private function mockDashboard(bool $productAccess): void
    {
        $permissions = Mockery::mock(PermissionService::class);
        $permissions->shouldReceive('hasPermission')->andReturnUsing(
            static fn (User $user, string $permission): bool => $productAccess && $permission === 'products.view'
        );
        $this->app->instance(PermissionService::class, $permissions);

        $cca = Mockery::mock(CallCenterAgentEligibilityService::class);
        $cca->shouldReceive('isEligible')->andReturn(false);
        $this->app->instance(CallCenterAgentEligibilityService::class, $cca);

        foreach ([
            [ResellerDashboardOrdersOverviewService::class, 'countsFor', []],
            [ResellerDashboardCallCenterOverviewService::class, 'countsFor', []],
            [ResellerDashboardMyTeamService::class, 'summaryFor', ['team_members' => 0, 'active_members' => 0, 'inactive_members' => 0, 'referral_link' => null]],
            [ResellerDashboardIntroducerBonusTargetService::class, 'progressFor', []],
            [ResellerDashboardCourierPerformanceService::class, 'dashboardSummaryFor', ['available' => false, 'reason' => 'forbidden']],
            [ResellerDashboardSellersLeaderboardService::class, 'canView', false],
            [\App\Services\Dashboard\ResellerDashboardCallCentersService::class, 'for', ['rows' => null, 'message' => 'Call centers are unavailable.']],
        ] as [$class, $method, $value]) {
            $mock = Mockery::mock($class);
            $mock->shouldReceive($method)->andReturn($value);
            $this->app->instance($class, $mock);
        }
        $sales = Mockery::mock(ResellerDashboardTotalSalesService::class);
        $sales->shouldReceive('chartFor')->andReturn(['year' => 2026, 'market' => [], 'years' => [2026], 'months' => [], 'totals' => []]);
        $sales->shouldReceive('marketsFor')->andReturn([]);
        $this->app->instance(ResellerDashboardTotalSalesService::class, $sales);
        $menu = Mockery::mock(MenuService::class);
        $menu->shouldReceive('getForUser')->andReturn(new Menu);
        $this->app->instance(MenuService::class, $menu);
    }

    private function createSchema(): void
    {
        Schema::create('companies', function (Blueprint $table): void {
            $table->id();
            $table->string('status');
            $table->softDeletes();
        });
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->string('status');
            $table->softDeletes();
        });
        Schema::create('markets', function (Blueprint $table): void {
            $table->id();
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
            $table->string('name');
            $table->unsignedBigInteger('supplier_id');
            $table->unsignedBigInteger('market_id');
            $table->string('status');
            $table->boolean('system_visible');
            $table->string('approval_status')->nullable();
            $table->text('pending_changes')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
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
    }
}
