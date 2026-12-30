<?php

namespace Tests\Feature\Dashboard;

use App\Services\Dashboard\ResellerDashboardCallCenterOverviewService;
use App\Services\Dashboard\ResellerDashboardCourierPerformanceService;
use App\Services\Dashboard\ResellerDashboardIntroducerBonusService;
use App\Services\Dashboard\ResellerDashboardIntroducerBonusTargetService;
use App\Services\Dashboard\ResellerDashboardMyTeamService;
use App\Services\Dashboard\ResellerDashboardOrdersOverviewService;
use App\Services\Dashboard\ResellerDashboardSalesSummaryService;
use App\Services\Dashboard\ResellerDashboardSellersLeaderboardService;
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

class ResellerDashboardIntroducerBonusTest extends TestCase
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

        Schema::create('portals', function (Blueprint $table): void {
            $table->id();
            $table->string('code');
        });
        Schema::create('companies', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('portal_id');
            $table->unsignedBigInteger('owner_user_id');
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
        Schema::create('introducer_bonus_monthly_batches', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('market_id');
            $table->unsignedBigInteger('currency_id');
            $table->string('currency_code_snapshot');
            $table->unsignedSmallInteger('period_year');
            $table->unsignedTinyInteger('period_month');
            $table->decimal('payable_total', 15, 2);
            $table->string('status');
        });
        Schema::create('introducer_bonus_lines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('batch_id');
            $table->unsignedBigInteger('introducer_user_id');
            $table->unsignedBigInteger('order_id');
            $table->decimal('amount', 15, 2);
            $table->string('currency_code_snapshot');
        });
        Schema::create('introducer_bonus_payments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('batch_id')->unique();
            $table->decimal('amount', 15, 2);
            $table->unsignedBigInteger('currency_id');
            $table->string('currency_code_snapshot');
        });

        DB::table('portals')->insert([
            ['id' => 1, 'code' => 'RESELLER'],
            ['id' => 2, 'code' => 'SUPPLIER'],
        ]);
        DB::table('companies')->insert([
            ['id' => 1, 'portal_id' => 1, 'owner_user_id' => 101],
            ['id' => 2, 'portal_id' => 1, 'owner_user_id' => 202],
            ['id' => 3, 'portal_id' => 2, 'owner_user_id' => 303],
        ]);
        DB::table('currencies')->insert([
            ['id' => 1, 'iso_code' => 'LKR'],
            ['id' => 2, 'iso_code' => 'MYR'],
        ]);
        DB::table('markets')->insert([
            ['id' => 1, 'code' => 'lk', 'currency_id' => 1, 'is_active' => true],
            ['id' => 2, 'code' => 'my', 'currency_id' => 2, 'is_active' => true],
        ]);
        DB::table('reseller_market_access')->insert([
            ['company_id' => 1, 'market_id' => 1],
            ['company_id' => 1, 'market_id' => 2],
            ['company_id' => 2, 'market_id' => 1],
            ['company_id' => 3, 'market_id' => 1],
        ]);
    }

    public function test_unpaid_batches_remain_outstanding_and_paid_batches_are_excluded(): void
    {
        $unpaid = $this->batch('GENERATED', '150.00', 2025, 1);
        $this->line($unpaid, 101, 11, '50.00');
        $this->line($unpaid, 101, 12, '100.00');
        $paid = $this->batch('PAID', '75.00', 2025, 2);
        $this->line($paid, 101, 13, '75.00');
        $this->payment($paid, '75.00');

        $this->assertSame(
            [
                'amount' => 'LKR 150.00',
                'orders' => 2,
                'notice' => 'Recorded unpaid batches only; ungenerated months are not included.',
            ],
            app(ResellerDashboardIntroducerBonusService::class)->summaryFor($this->actor(1, 101))
        );
    }

    public function test_duplicate_lines_do_not_inflate_amount_or_order_count(): void
    {
        $batch = $this->batch('GENERATED', '100.00', 2025, 3);
        $this->line($batch, 101, 11, '50.00');
        $this->line($batch, 101, 11, '50.00');
        $this->line($batch, 101, 12, '50.00');
        $this->line($batch, 101, 13, '0.00');

        $summary = app(ResellerDashboardIntroducerBonusService::class)->summaryFor($this->actor(1, 101));
        $this->assertSame('LKR 100.00', $summary['amount']);
        $this->assertSame(2, $summary['orders']);
    }

    public function test_only_the_authorized_reseller_owner_sees_their_own_market_lines(): void
    {
        $batch = $this->batch('GENERATED', '150.00', 2025, 3);
        $this->line($batch, 101, 11, '50.00');
        $this->line($batch, 202, 12, '100.00');
        $foreignMarket = $this->batch('GENERATED', '10.00', 2025, 3, 2, 2, 'MYR');
        $this->line($foreignMarket, 101, 13, '10.00', 'MYR');

        $service = app(ResellerDashboardIntroducerBonusService::class);
        $this->assertSame('LKR 50.00', $service->summaryFor($this->actor(1, 101))['amount']);
        $this->assertSame('LKR 100.00', $service->summaryFor($this->actor(2, 202))['amount']);
        $this->assertNull($service->summaryFor($this->actor(1, 202))['orders']);
        $this->assertNull($service->summaryFor($this->actor(1, 101, 'EMPLOYEE'))['orders']);
        $this->assertNull($service->summaryFor($this->actor(3, 303))['orders']);
    }

    public function test_empty_and_ungenerated_history_is_labeled_as_incomplete(): void
    {
        $summary = app(ResellerDashboardIntroducerBonusService::class)->summaryFor($this->actor(1, 101));
        $this->assertSame('LKR 0.00', $summary['amount']);
        $this->assertSame(0, $summary['orders']);
        $this->assertStringContainsString('ungenerated months are not included', $summary['notice']);
    }

    public function test_inconsistent_settlement_or_duplicate_amount_is_not_presented_as_a_balance(): void
    {
        $batch = $this->batch('GENERATED', '50.00', 2025, 3);
        $this->line($batch, 101, 11, '50.00');
        $this->payment($batch, '50.00');
        $service = app(ResellerDashboardIntroducerBonusService::class);

        $this->assertSame('Unavailable', $service->summaryFor($this->actor(1, 101))['amount']);
        DB::table('introducer_bonus_payments')->delete();
        $this->line($batch, 101, 11, '60.00');
        $summary = $service->summaryFor($this->actor(1, 101));
        $this->assertSame('Unavailable', $summary['amount']);
        $this->assertNull($summary['orders']);
        $this->assertStringContainsString('inconsistent', $summary['notice']);
    }

    public function test_paid_batch_requires_a_matching_full_payment(): void
    {
        $batch = $this->batch('PAID', '100.00', 2025, 3);
        $this->line($batch, 101, 11, '50.00');
        $service = app(ResellerDashboardIntroducerBonusService::class);
        $this->assertSame('Unavailable', $service->summaryFor($this->actor(1, 101))['amount']);

        $this->payment($batch, '50.00');
        $this->assertSame('Unavailable', $service->summaryFor($this->actor(1, 101))['amount']);
        DB::table('introducer_bonus_payments')->where('batch_id', $batch)->update(['amount' => '100.00']);
        $this->assertSame('LKR 0.00', $service->summaryFor($this->actor(1, 101))['amount']);
    }

    public function test_dashboard_renders_recorded_amount_count_and_unavailable_percentage(): void
    {
        $batch = $this->batch('GENERATED', '50.00', 2025, 3);
        $this->line($batch, 101, 11, '50.00');
        $actor = $this->actor(1, 101);
        $this->actingAs($actor);
        $this->withoutMiddleware();
        $this->mock(MenuService::class)->shouldReceive('getForUser')->andReturn(new Menu);
        $this->mock(PermissionService::class)->shouldReceive('hasPermission')->andReturn(false);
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
        $this->mock(ResellerDashboardIntroducerBonusTargetService::class)->shouldReceive('progressFor')->andReturn([]);
        $this->mock(ResellerDashboardCourierPerformanceService::class)->shouldReceive('dashboardSummaryFor')
            ->andReturn(['reason' => 'forbidden']);
        $this->mock(ResellerDashboardSellersLeaderboardService::class)->shouldReceive('canView')->andReturn(false);
        $this->mock(\App\Services\Dashboard\ResellerDashboardCallCentersService::class)->shouldReceive('for')
            ->andReturn(['rows' => null, 'message' => 'Call centers are unavailable.']);

        $response = $this->get(route('dashboard'));
        $response->assertOk();
        $html = $response->getContent();
        $card = strstr($html, 'Ongoing Introducer Bonus');
        $this->assertNotFalse($card);
        $card = strstr($card, 'data-introducer-bonus-target-status', true);
        $this->assertNotFalse($card);
        $this->assertStringContainsString('LKR 50.00', $card);
        $this->assertStringContainsString('1 Order', $card);
        $this->assertStringContainsString('Percentage unavailable', $card);
        $this->assertStringContainsString('ungenerated months are not included', $card);
        $this->assertStringNotContainsString('20,705', $card);
        $this->assertStringNotContainsString('475 Orders', $card);
        $this->assertStringNotContainsString('4.75%', $card);
    }

    private function actor(int $companyId, int $userId, string $type = 'OWNER'): User
    {
        $actor = new User(['id' => $userId, 'company_id' => $companyId, 'user_type' => $type]);
        $actor->setRelation('company', Company::query()->findOrFail($companyId));

        return $actor;
    }

    private function batch(
        string $status,
        string $total,
        int $year,
        int $month,
        int $market = 1,
        int $currency = 1,
        string $code = 'LKR',
    ): int {
        return DB::table('introducer_bonus_monthly_batches')->insertGetId([
            'market_id' => $market,
            'currency_id' => $currency,
            'currency_code_snapshot' => $code,
            'period_year' => $year,
            'period_month' => $month,
            'payable_total' => $total,
            'status' => $status,
        ]);
    }

    private function line(int $batch, int $introducer, int $order, string $amount, string $currency = 'LKR'): void
    {
        DB::table('introducer_bonus_lines')->insert([
            'batch_id' => $batch,
            'introducer_user_id' => $introducer,
            'order_id' => $order,
            'amount' => $amount,
            'currency_code_snapshot' => $currency,
        ]);
    }

    private function payment(int $batch, string $amount): void
    {
        DB::table('introducer_bonus_payments')->insert([
            'batch_id' => $batch,
            'amount' => $amount,
            'currency_id' => 1,
            'currency_code_snapshot' => 'LKR',
        ]);
    }
}
