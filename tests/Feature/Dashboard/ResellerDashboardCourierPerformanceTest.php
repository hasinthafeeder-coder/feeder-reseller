<?php

namespace Tests\Feature\Dashboard;

use App\Services\Dashboard\ResellerDashboardCourierPerformanceService;
use Carbon\CarbonImmutable;
use Feeder\Core\Enums\OrderStatus;
use Feeder\Core\Enums\ResellerReturnReason;
use Feeder\Core\Services\Courier\Performance\CourierPerformanceScope;
use Feeder\Core\Services\Courier\Performance\CourierPerformanceService;
use Illuminate\Validation\ValidationException;
use Tests\Support\BuildsCourierPerformanceFixtures;
use Tests\Support\SetsUpMarketData;
use Tests\Support\UsesMysqlTestDatabase;
use Tests\TestCase;

class ResellerDashboardCourierPerformanceTest extends TestCase
{
    use BuildsCourierPerformanceFixtures;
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

    public function test_outcomes_are_classified_with_exclusions_and_diagnostics_reported_separately(): void
    {
        $reseller = $this->makeCourierFixtureReseller(['dashboard.view']);
        $lk = $this->marketByCode('lk');
        $courier = $this->makeCourierFixture('Classification Courier');

        $this->makeOutcomeOrders(3, $reseller, $lk, $courier, OrderStatus::DELIVERED);
        $this->makeOutcomeOrder($reseller, $lk, $courier, OrderStatus::RETURNED, ['return_reason' => ResellerReturnReason::OTHER->value]);
        $this->makeOutcomeOrder($reseller, $lk, $courier, OrderStatus::RETURNED);
        $this->makeOutcomeOrder($reseller, $lk, $courier, OrderStatus::RETURNED, ['after_hours' => true, 'return_reason' => ResellerReturnReason::OUT_OF_OFFICE->value]);
        $this->makeOutcomeOrder($reseller, $lk, $courier, OrderStatus::RETURNED, ['after_hours' => true]);
        $this->makeOutcomeOrder($reseller, $lk, $courier, OrderStatus::RETURNED, ['duplicate_warning_overridden' => true, 'return_reason' => ResellerReturnReason::DUPLICATE->value]);
        $this->makeOutcomeOrder($reseller, $lk, $courier, OrderStatus::RETURNED, ['after_hours' => true, 'duplicate_warning_overridden' => true, 'return_reason' => ResellerReturnReason::OTHER->value]);

        $this->makeOutcomeOrder($reseller, $lk, $courier, OrderStatus::DISPATCHED);
        $this->makeOutcomeOrder($reseller, $lk, $courier, OrderStatus::DELIVERED, outcomeAt: CarbonImmutable::now()->subDays(200));
        $this->makeOutcomeOrder($reseller, $lk, $courier, OrderStatus::DELIVERED, ['delivered_at' => null]);
        $this->makeOutcomeOrder($reseller, $lk, $courier, OrderStatus::RETURNED, ['returned_at' => null]);
        $this->makeOutcomeOrder($reseller, $lk, null, OrderStatus::RETURNED);

        $summary = app(ResellerDashboardCourierPerformanceService::class)->dashboardSummaryFor($reseller);

        $this->assertTrue($summary['available']);
        $this->assertSame('lk', $summary['market']['code']);
        $this->assertCount(1, $summary['couriers']);

        $row = $summary['couriers'][0];
        $this->assertSame($courier['courier']->id, $row['courier_id']);
        $this->assertSame(3, $row['delivered']);
        $this->assertSame(2, $row['failed']);
        $this->assertSame(5, $row['eligible']);
        $this->assertSame(
            ['after_hours' => 2, 'duplicate' => 1, 'after_hours_and_duplicate' => 1, 'total' => 4],
            $row['excluded'],
        );
        $this->assertSame(60.0, $row['success_rate']);
        $this->assertNotNull($row['ranking_score']);
        $this->assertLessThan(60.0, $row['ranking_score']);
        $this->assertSame(CourierPerformanceService::SAMPLE_INSUFFICIENT, $row['sample_status']);
        $this->assertNull($row['rank']);

        $this->assertSame(['undated_outcomes' => 2, 'unattributed_outcomes' => 1], $summary['diagnostics']);
    }

    public function test_only_couriers_meeting_the_minimum_sample_are_ranked(): void
    {
        $reseller = $this->makeCourierFixtureReseller(['dashboard.view']);
        $lk = $this->marketByCode('lk');
        $small = $this->makeCourierFixture('Small Sample Courier');
        $large = $this->makeCourierFixture('Large Sample Courier');

        $this->makeOutcomeOrders(29, $reseller, $lk, $small, OrderStatus::DELIVERED);
        $this->makeOutcomeOrders(28, $reseller, $lk, $large, OrderStatus::DELIVERED);
        $this->makeOutcomeOrders(2, $reseller, $lk, $large, OrderStatus::RETURNED);

        $couriers = app(ResellerDashboardCourierPerformanceService::class)->dashboardSummaryFor($reseller)['couriers'];

        $this->assertSame($large['courier']->id, $couriers[0]['courier_id']);
        $this->assertSame(30, $couriers[0]['eligible']);
        $this->assertSame(1, $couriers[0]['rank']);
        $this->assertSame(CourierPerformanceService::SAMPLE_SUFFICIENT, $couriers[0]['sample_status']);

        $this->assertSame($small['courier']->id, $couriers[1]['courier_id']);
        $this->assertSame(100.0, $couriers[1]['success_rate']);
        $this->assertNull($couriers[1]['rank']);
        $this->assertSame(CourierPerformanceService::SAMPLE_INSUFFICIENT, $couriers[1]['sample_status']);
    }

    public function test_results_are_isolated_to_the_resellers_company_and_selected_market(): void
    {
        $reseller = $this->makeCourierFixtureReseller(['dashboard.view'], ['lk', 'my']);
        $otherReseller = $this->makeCourierFixtureReseller(['dashboard.view'], ['lk']);
        $lk = $this->marketByCode('lk');
        $my = $this->marketByCode('my');
        $courier = $this->makeCourierFixture('Shared Courier');

        $this->makeOutcomeOrders(2, $reseller, $lk, $courier, OrderStatus::DELIVERED);
        $this->makeOutcomeOrders(5, $reseller, $my, $courier, OrderStatus::DELIVERED);
        $this->makeOutcomeOrders(7, $otherReseller, $lk, $courier, OrderStatus::RETURNED);

        $service = app(ResellerDashboardCourierPerformanceService::class);

        $lkRow = $service->dashboardSummaryFor($reseller)['couriers'][0];
        $this->assertSame(2, $lkRow['delivered']);
        $this->assertSame(0, $lkRow['failed']);

        $myReport = $service->reportFor($reseller, $my->id, null);
        $this->assertSame(5, $myReport['summary']['couriers'][0]['delivered']);
        $this->assertSame(0, $myReport['summary']['couriers'][0]['failed']);

        $otherRow = $service->dashboardSummaryFor($otherReseller)['couriers'][0];
        $this->assertSame(0, $otherRow['delivered']);
        $this->assertSame(7, $otherRow['failed']);

        $this->expectException(ValidationException::class);
        $service->reportFor($otherReseller, $my->id, null);
    }

    public function test_dashboard_card_renders_real_courier_rows(): void
    {
        $reseller = $this->makeCourierFixtureReseller(['dashboard.view']);
        $courier = $this->makeCourierFixture('Dashboard Card Courier');
        $this->makeOutcomeOrders(2, $reseller, $this->marketByCode('lk'), $courier, OrderStatus::DELIVERED);

        $response = $this->actingAs($reseller)->get(route('dashboard'));

        $response->assertOk();
        $response->assertSee('Dashboard Card Courier');
        $response->assertSee(route('dashboard.courier-performance', ['market_id' => $this->marketByCode('lk')->id]), false);
        $response->assertDontSee('DHL Express');
    }

    public function test_dashboard_hides_courier_card_without_dashboard_view_and_detail_page_is_forbidden(): void
    {
        $reseller = $this->makeCourierFixtureReseller([]);
        $courier = $this->makeCourierFixture('Hidden Courier');
        $this->makeOutcomeOrders(1, $reseller, $this->marketByCode('lk'), $courier, OrderStatus::DELIVERED);

        $dashboard = $this->actingAs($reseller)->get(route('dashboard'));
        $dashboard->assertOk();
        $dashboard->assertDontSee('resellerCourierPerformanceCard', false);
        $dashboard->assertDontSee('Courier performance is unavailable.');
        $dashboard->assertDontSee('Hidden Courier');

        $this->actingAs($reseller)
            ->get(route('dashboard.courier-performance'))
            ->assertForbidden();
    }

    public function test_detail_page_shows_district_comparison_and_single_courier_city_breakdown(): void
    {
        $reseller = $this->makeCourierFixtureReseller(['dashboard.view']);
        $lk = $this->marketByCode('lk');
        $alpha = $this->makeCourierFixture('Alpha Courier', 'Colombo', 'Alpha Colombo 03');
        $beta = $this->makeCourierFixture('Beta Courier', ' COLOMBO ', 'Beta Colombo 05');
        $alphaGampaha = $this->makeCourierCityFixture($alpha['courier'], 'Gampaha', 'Alpha Negombo');

        $this->makeOutcomeOrders(2, $reseller, $lk, $alpha, OrderStatus::DELIVERED);
        $this->makeOutcomeOrder($reseller, $lk, $alpha, OrderStatus::RETURNED, city: $alphaGampaha);
        $this->makeOutcomeOrder($reseller, $lk, $beta, OrderStatus::DELIVERED);

        $response = $this->actingAs($reseller)->get(route('dashboard.courier-performance', [
            'market_id' => $lk->id,
            'courier_id' => $alpha['courier']->id,
        ]));

        $response->assertOk();
        $report = $response->viewData('report');

        $districts = collect($report['districts'])->keyBy('key');
        $this->assertSame(['COLOMBO', 'GAMPAHA'], $districts->keys()->all());
        $this->assertSame('Colombo', $districts['COLOMBO']['label']);
        $this->assertEqualsCanonicalizing(
            [$alpha['courier']->id, $beta['courier']->id],
            array_column($districts['COLOMBO']['couriers'], 'courier_id'),
        );

        $cities = collect($report['city_breakdown']['cities'])->keyBy('label');
        $this->assertSame(['Alpha Colombo 03', 'Alpha Negombo'], $cities->keys()->sort()->values()->all());
        $this->assertSame(2, $cities['Alpha Colombo 03']['delivered']);
        $this->assertSame(1, $cities['Alpha Negombo']['failed']);
        $response->assertDontSee('Beta Colombo 05');
    }

    public function test_detail_totals_row_shows_no_rank_badge_and_diagnostics_state_their_date_scopes(): void
    {
        $reseller = $this->makeCourierFixtureReseller(['dashboard.view']);
        $lk = $this->marketByCode('lk');
        $courier = $this->makeCourierFixture('Totals Row Courier');

        $this->makeOutcomeOrders(2, $reseller, $lk, $courier, OrderStatus::DELIVERED);
        $this->makeOutcomeOrder($reseller, $lk, $courier, OrderStatus::DELIVERED, ['delivered_at' => null]);
        $this->makeOutcomeOrder($reseller, $lk, null, OrderStatus::RETURNED);

        $html = $this->actingAs($reseller)
            ->get(route('dashboard.courier-performance', ['market_id' => $lk->id]))
            ->assertOk()
            ->getContent();
        $text = preg_replace('/\s+/', ' ', $html);

        $this->assertSame(1, preg_match('#<tbody>(.*?)</tbody>\s*<tfoot>(.*?)</tfoot>#s', $html, $table));
        $this->assertStringContainsString('Totals Row Courier', $table[1]);
        $this->assertStringContainsString('Insufficient sample', $table[1]);
        $this->assertStringNotContainsString('Insufficient sample', $table[2]);
        $this->assertStringContainsString('<span class="text-body">—</span>', $table[2]);

        $this->assertStringContainsString('1 delivered/returned order(s) without an outcome date (any period)', $text);
        $this->assertStringContainsString(
            '1 order(s) delivered or returned within the last '.CourierPerformanceScope::WINDOW_DAYS.' days without a courier shipment',
            $text,
        );
    }

    public function test_city_breakdown_rejects_a_courier_outside_the_resellers_scope(): void
    {
        $reseller = $this->makeCourierFixtureReseller(['dashboard.view']);
        $otherReseller = $this->makeCourierFixtureReseller(['dashboard.view']);
        $lk = $this->marketByCode('lk');
        $foreign = $this->makeCourierFixture('Foreign Courier');
        $this->makeOutcomeOrder($otherReseller, $lk, $foreign, OrderStatus::DELIVERED);

        $this->actingAs($reseller)
            ->from(route('dashboard'))
            ->get(route('dashboard.courier-performance', ['courier_id' => $foreign['courier']->id]))
            ->assertSessionHasErrors('courier_id');
    }
}
