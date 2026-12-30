<?php

namespace Tests\Feature\Dashboard;

use App\Services\Dashboard\ResellerDashboardCallCenterOverviewService;
use App\Services\Dashboard\ResellerDashboardCallCentersService;
use App\Services\Dashboard\ResellerDashboardCourierPerformanceService;
use App\Services\Dashboard\ResellerDashboardIntroducerBonusTargetService;
use App\Services\Dashboard\ResellerDashboardMyTeamService;
use App\Services\Dashboard\ResellerDashboardOrdersOverviewService;
use App\Services\Dashboard\ResellerDashboardSellersLeaderboardService;
use App\Services\Dashboard\ResellerDashboardTotalSalesService;
use Carbon\CarbonImmutable;
use Feeder\Core\Authorization\Menu\Menu;
use Feeder\Core\Authorization\Services\MenuService;
use Feeder\Core\Authorization\Services\PermissionService;
use Feeder\Core\Models\User;
use Feeder\Core\Services\Order\CallCenterAgentEligibilityService;
use Feeder\Core\Support\MarketBusinessDateResolver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class ResellerDashboardSellersLeaderboardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (! in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('The SQLite PDO driver is required for isolated leaderboard tests.');
        }

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.url' => null]);
        DB::purge('sqlite');
        $this->createSchema();
        CarbonImmutable::setTestNow('2026-03-15 12:00:00 UTC');
        $this->mockAccess(true, false);

        DB::table('portals')->insert([['id' => 1, 'code' => 'RESELLER'], ['id' => 2, 'code' => 'SUPPLIER']]);
        DB::table('currencies')->insert([
            ['id' => 1, 'iso_code' => 'LKR', 'symbol' => 'Rs'],
            ['id' => 2, 'iso_code' => 'MYR', 'symbol' => 'RM'],
        ]);
        DB::table('markets')->insert([
            ['id' => 1, 'code' => 'lk', 'name' => 'Sri Lanka', 'currency_id' => 1, 'is_active' => true],
            ['id' => 2, 'code' => 'my', 'name' => 'Malaysia', 'currency_id' => 2, 'is_active' => true],
        ]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_default_month_ranks_company_cod_once_and_renders_company_owner_and_logo(): void
    {
        $actor = $this->company(1, 'First Company', 'Amali', 'Perera', 'LOGO123456');
        $this->company(2, 'Second Company', 'Nimal', 'Silva');
        $this->company(3, 'Supplier', 'Not', 'Reseller', null, 2);
        $this->order(1, 1, 500, '2026-02-28 18:30:00');
        $this->order(2, 1, 250, '2026-03-20 12:00:00');
        $this->order(3, 2, 1000, '2026-03-01 00:00:00');
        $this->order(4, 1, 8000, '2026-02-28 18:29:59');
        $this->order(5, 1, 9000, '2026-03-31 18:30:00');
        $this->order(6, 1, 10000, '2026-03-15 12:00:00', 'CANCELLED');
        $this->order(7, 1, 11000, '2026-03-15 12:00:00', 'DELIVERED', 2, 2);
        $this->order(8, 1, 12000, '2026-03-15 12:00:00');
        $this->order(9, 3, 13000, '2026-03-15 12:00:00');
        DB::table('users')->insert(['id' => 10, 'company_id' => 1, 'status' => 'ACTIVE']);
        $this->order(10, 1, 0, '2026-03-15 12:00:00');
        DB::table('orders')->where('id', 10)->update(['reseller_id' => 10]);
        $this->order(11, 1, 14000, '2026-03-15 12:00:00', 'DELIVERED', 1, 2);
        $this->order(12, 1, 15000, '2026-03-15 12:00:00');
        DB::table('orders')->where('id', 12)->update(['delivered_at' => null]);
        DB::table('order_payment_submissions')->insert([
            ['order_id' => 1, 'method' => 'BANK_TRANSFER', 'review_status' => 'REJECTED'],
            ['order_id' => 1, 'method' => 'BANK_TRANSFER', 'review_status' => 'REJECTED'],
            ['order_id' => 8, 'method' => 'BANK_TRANSFER', 'review_status' => 'APPROVED'],
        ]);

        $result = app(ResellerDashboardSellersLeaderboardService::class)->leaderboardFor($actor);

        $this->assertSame('month', $result['period']);
        $this->assertCount(2, $result['entries']);
        $this->assertSame(['Second Company', 'First Company'], array_column($result['entries'], 'company_name'));
        $this->assertSame('1,000.00', $result['entries'][0]['cod']);
        $this->assertSame(1, $result['entries'][0]['orders']);
        $this->assertSame('750.00', $result['entries'][1]['cod']);
        $this->assertSame(3, $result['entries'][1]['orders']);
        $this->assertSame(2, $result['own_entry']['rank']);
        $this->assertSame('First Company', $result['own_entry']['company_name']);
        $this->assertSame('750.00', $result['own_entry']['cod']);
        $this->assertSame(3, $result['own_entry']['orders']);

        $response = $this->actingAs($actor)->get(route('dashboard.sellers-leaderboard'));
        $response->assertOk()->assertSee('value="month" selected', false)
            ->assertSee('First Company')->assertSee('Amali Perera')
            ->assertSee('Nimal Silva')->assertSee('750.00')
            ->assertSee('Your company rank')->assertSee('#2')
            ->assertSee(route('files.thumbnail', ['uuid' => 'LOGO123456', 'size' => 'md']), false)
            ->assertSee(asset('assets/images/profile.jpg'), false)
            ->assertDontSee('Mark Stjohn');
    }

    public function test_all_time_includes_history_and_uses_stable_tie_order(): void
    {
        $actor = $this->company(1, 'First', 'First', 'Owner');
        $this->company(2, 'Second', 'Second', 'Owner');
        $this->company(3, 'Zero', 'Zero', 'Owner');
        $this->order(1, 1, 100, '2025-01-01 00:00:00');
        $this->order(2, 1, 50, '2026-03-02 00:00:00');
        $this->order(3, 2, 150, '2024-01-01 00:00:00');
        $this->order(4, 3, 0, '2024-01-01 00:00:00');

        $result = app(ResellerDashboardSellersLeaderboardService::class)->leaderboardFor($actor, 'all');
        $this->assertSame(['First', 'Second', 'Zero'], array_column($result['entries'], 'company_name'));
        $this->assertSame(['150.00', '150.00', '0.00'], array_column($result['entries'], 'cod'));
        $this->assertSame([2, 1, 1], array_column($result['entries'], 'orders'));

        $this->actingAs($actor)->get(route('dashboard.sellers-leaderboard', ['period' => 'all']))
            ->assertOk()->assertSee('value="all" selected', false)->assertSee('150.00');
        $this->actingAs($actor)->getJson(route('dashboard.sellers-leaderboard', ['period' => 'invalid']))
            ->assertUnprocessable();
    }

    public function test_period_filters_use_market_local_inclusive_start_and_exclusive_end(): void
    {
        $actor = $this->company(1, 'First', 'First', 'Owner');
        $periods = [
            'today' => ['2026-03-14 18:29:59', '2026-03-14 18:30:00', '2026-03-15 18:29:59', '2026-03-15 18:30:00'],
            'week' => ['2026-03-08 18:29:59', '2026-03-08 18:30:00', '2026-03-15 18:29:59', '2026-03-15 18:30:00'],
            'month' => ['2026-02-28 18:29:59', '2026-02-28 18:30:00', '2026-03-31 18:29:59', '2026-03-31 18:30:00'],
            'year' => ['2025-12-31 18:29:59', '2025-12-31 18:30:00', '2026-12-31 18:29:59', '2026-12-31 18:30:00'],
        ];

        foreach ($periods as $period => [$before, $start, $last, $end]) {
            DB::table('orders')->delete();
            $this->order(1, 1, 100, $before);
            $this->order(2, 1, 10, $start);
            $this->order(3, 1, 20, $last);
            $this->order(4, 1, 200, $end);

            $result = app(ResellerDashboardSellersLeaderboardService::class)->leaderboardFor($actor, $period);
            $this->assertSame('30.00', $result['own_entry']['cod'], $period);
            $this->assertSame(2, $result['own_entry']['orders'], $period);
            $this->actingAs($actor)->get(route('dashboard.sellers-leaderboard', ['period' => $period]))
                ->assertOk()->assertSee('value="'.$period.'" selected', false)->assertSee('30.00');
        }

        $all = app(ResellerDashboardSellersLeaderboardService::class)->leaderboardFor($actor, 'all');
        $this->assertSame('330.00', $all['own_entry']['cod']);
        $this->assertSame(4, $all['own_entry']['orders']);
    }

    public function test_own_rank_changes_with_period_and_uses_authenticated_company_not_owner(): void
    {
        $this->company(1, 'First', 'First', 'Owner', 'LOGO123456');
        $this->company(2, 'Second', 'Second', 'Owner');
        DB::table('users')->insert(['id' => 100, 'company_id' => 1, 'status' => 'ACTIVE']);
        $actor = User::query()->findOrFail(100);
        $this->order(1, 1, 100, '2026-03-15 00:00:00');
        $this->order(2, 2, 200, '2026-03-15 00:00:00');
        $this->order(3, 1, 500, '2026-03-02 00:00:00');
        $this->order(4, 2, 1000, '2026-01-02 00:00:00');
        $this->order(5, 1, 2000, '2025-01-02 00:00:00');

        foreach (['today' => 2, 'week' => 2, 'month' => 1, 'year' => 2, 'all' => 1] as $period => $rank) {
            $result = app(ResellerDashboardSellersLeaderboardService::class)->leaderboardFor($actor, $period);
            $this->assertSame($rank, $result['own_entry']['rank'], $period);
            $this->assertSame('First', $result['own_entry']['company_name']);
            $this->actingAs($actor)->get(route('dashboard.sellers-leaderboard', ['period' => $period]))
                ->assertOk()->assertSee('value="'.$period.'" selected', false)->assertSee('#'.$rank)
                ->assertSee(route('files.thumbnail', ['uuid' => 'LOGO123456', 'size' => 'md']), false);
        }
    }

    public function test_own_rank_is_available_beyond_the_scrollable_rows_and_when_unranked(): void
    {
        $actor = $this->company(1, 'My Company', 'My', 'Owner');
        $this->order(1, 1, 1, '2026-03-10 00:00:00');
        for ($id = 2; $id <= 16; $id++) {
            $this->company($id, 'Company '.$id, 'Other', 'Owner');
            $this->order($id, $id, $id, '2026-03-10 00:00:00');
        }

        $result = app(ResellerDashboardSellersLeaderboardService::class)->leaderboardFor($actor);
        $this->assertCount(16, $result['entries']);
        $this->assertSame(16, $result['own_entry']['rank']);
        $this->actingAs($actor)->get(route('dashboard.sellers-leaderboard'))
            ->assertOk()->assertSee('data-leaderboard-scroll', false)
            ->assertSee('height: 38rem;', false)->assertSee('overflow: auto;', false)
            ->assertSee('data-leaderboard-own-rank', false)->assertSee('#16');

        $result = app(ResellerDashboardSellersLeaderboardService::class)->leaderboardFor($actor, 'today');
        $this->assertNull($result['own_entry']);
        $this->actingAs($actor)->get(route('dashboard.sellers-leaderboard', ['period' => 'today']))
            ->assertOk()->assertSee('Unranked')->assertSee('No eligible orders for this period.');

        $this->order(17, 2, 500, '2026-03-15 00:00:00');
        $this->actingAs($actor)->get(route('dashboard.sellers-leaderboard', ['period' => 'today']))
            ->assertOk()->assertSee('Unranked')->assertSee('Company 2')->assertDontSee('#1');
    }

    public function test_empty_and_market_access_and_authorization(): void
    {
        $actor = $this->company(1, 'First', 'First', 'Owner');
        $other = $this->company(2, 'Other', 'Other', 'Owner');
        $supplier = $this->company(3, 'Supplier', 'Supplier', 'Owner', null, 2);
        DB::table('reseller_market_access')->where('company_id', 2)->delete();
        $this->order(1, 1, 100, '2025-01-01 00:00:00');

        $this->actingAs($actor)->get(route('dashboard.sellers-leaderboard'))
            ->assertOk()->assertSee('No eligible orders for this period.');
        $this->actingAs($other)->get(route('dashboard.sellers-leaderboard', ['period' => 'all']))
            ->assertOk()->assertSee('Sri Lanka market data is unavailable')->assertDontSee('First');
        $this->actingAs($supplier)->get(route('dashboard.sellers-leaderboard'))->assertForbidden();

        $this->mockAccess(false, false);
        $this->actingAs($actor)->get(route('dashboard.sellers-leaderboard'))->assertForbidden();
        $this->mockAccess(true, true);
        $this->actingAs($actor)->get(route('dashboard.sellers-leaderboard'))->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->getJson(route('dashboard.sellers-leaderboard'))->assertUnauthorized();
    }

    public function test_dashboard_renders_live_leaderboard_without_disturbing_other_cards(): void
    {
        $actor = $this->company(1, 'Dashboard Company', 'Real', 'Owner');
        $this->order(1, 1, 321, '2026-03-10 00:00:00');
        foreach ([
            [ResellerDashboardOrdersOverviewService::class, 'countsFor', []],
            [ResellerDashboardCallCenterOverviewService::class, 'countsFor', []],
            [ResellerDashboardMyTeamService::class, 'summaryFor', ['team_members' => 0, 'active_members' => 0, 'inactive_members' => 0, 'referral_link' => null]],
            [ResellerDashboardIntroducerBonusTargetService::class, 'progressFor', []],
            [ResellerDashboardCourierPerformanceService::class, 'dashboardSummaryFor', ['available' => false, 'reason' => 'forbidden']],
            [ResellerDashboardCallCentersService::class, 'for', ['rows' => null, 'message' => 'Call centers are unavailable.']],
        ] as [$class, $method, $value]) {
            $mock = Mockery::mock($class);
            $mock->shouldReceive($method)->andReturn($value);
            $this->app->instance($class, $mock);
        }
        $sales = Mockery::mock(ResellerDashboardTotalSalesService::class, [app(MarketBusinessDateResolver::class)])->makePartial();
        $sales->shouldReceive('chartFor')->andReturn(['year' => 2026, 'market' => [], 'years' => [2026], 'months' => [], 'totals' => []]);
        $this->app->instance(ResellerDashboardTotalSalesService::class, $sales);
        $menu = Mockery::mock(MenuService::class);
        $menu->shouldReceive('getForUser')->andReturn(new Menu);
        $this->app->instance(MenuService::class, $menu);

        $this->actingAs($actor)->get(route('dashboard'))
            ->assertOk()->assertSee('Orders Overview')->assertSee('Total Sales')
            ->assertSee('Sellers Leaderboard')->assertSee('Dashboard Company')->assertSee('Real Owner')
            ->assertSee('321.00')->assertSee('value="month" selected', false)
            ->assertDontSee('Mark Stjohn');
    }

    private function mockAccess(bool $permitted, bool $isCca): void
    {
        $permissions = Mockery::mock(PermissionService::class);
        $permissions->shouldReceive('hasPermission')
            ->andReturnUsing(static fn (User $user, string $permission): bool => $permitted && $permission === 'dashboard.view');
        $this->app->instance(PermissionService::class, $permissions);

        $cca = Mockery::mock(CallCenterAgentEligibilityService::class);
        $cca->shouldReceive('isEligible')->andReturn($isCca);
        $this->app->instance(CallCenterAgentEligibilityService::class, $cca);
        $this->app->forgetInstance(ResellerDashboardSellersLeaderboardService::class);
    }

    private function company(int $id, string $name, string $first, string $last, ?string $logo = null, int $portal = 1): User
    {
        DB::table('companies')->insert(['id' => $id, 'name' => $name, 'portal_id' => $portal, 'owner_user_id' => $id, 'logo_uuid' => $logo, 'status' => 'ACTIVE']);
        DB::table('users')->insert(['id' => $id, 'company_id' => $id, 'status' => 'ACTIVE']);
        DB::table('user_profiles')->insert(['user_id' => $id, 'first_name' => $first, 'last_name' => $last]);
        DB::table('reseller_market_access')->insert(['company_id' => $id, 'market_id' => 1]);

        return User::query()->findOrFail($id);
    }

    private function order(int $id, int $company, int $amount, string $date, string $status = 'DELIVERED', int $market = 1, int $currency = 1): void
    {
        DB::table('orders')->insert([
            'id' => $id, 'reseller_company_id' => $company, 'reseller_id' => $company,
            'market_id' => $market, 'currency_id' => $currency, 'status' => $status,
            'customer_payable_amount' => $amount, 'delivered_at' => $date,
        ]);
    }

    private function createSchema(): void
    {
        Schema::create('portals', function (Blueprint $t): void {
            $t->id();
            $t->string('code');
        });
        Schema::create('currencies', function (Blueprint $t): void {
            $t->id();
            $t->string('iso_code');
            $t->string('symbol')->nullable();
            $t->softDeletes();
        });
        Schema::create('markets', function (Blueprint $t): void {
            $t->id();
            $t->string('code');
            $t->string('name');
            $t->unsignedBigInteger('currency_id');
            $t->boolean('is_active');
            $t->softDeletes();
        });
        Schema::create('companies', function (Blueprint $t): void {
            $t->id();
            $t->string('name');
            $t->unsignedBigInteger('portal_id');
            $t->unsignedBigInteger('owner_user_id')->nullable();
            $t->string('logo_uuid')->nullable();
            $t->string('status');
            $t->softDeletes();
        });
        Schema::create('users', function (Blueprint $t): void {
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->string('status');
            $t->softDeletes();
        });
        Schema::create('user_profiles', function (Blueprint $t): void {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('first_name');
            $t->string('last_name');
        });
        Schema::create('reseller_market_access', function (Blueprint $t): void {
            $t->id();
            $t->string('uuid')->nullable();
            $t->unsignedBigInteger('company_id');
            $t->unsignedBigInteger('market_id');
            $t->unsignedBigInteger('granted_by')->nullable();
            $t->timestamps();
        });
        Schema::create('orders', function (Blueprint $t): void {
            $t->id();
            $t->unsignedBigInteger('reseller_company_id');
            $t->unsignedBigInteger('reseller_id');
            $t->unsignedBigInteger('market_id');
            $t->unsignedBigInteger('currency_id');
            $t->string('status');
            $t->decimal('customer_payable_amount', 15, 2);
            $t->dateTime('delivered_at')->nullable();
        });
        Schema::create('order_payment_submissions', function (Blueprint $t): void {
            $t->id();
            $t->unsignedBigInteger('order_id');
            $t->string('method');
            $t->string('review_status');
        });
    }
}
