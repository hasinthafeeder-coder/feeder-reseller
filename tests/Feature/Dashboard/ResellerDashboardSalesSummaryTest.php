<?php

namespace Tests\Feature\Dashboard;

use App\Services\Dashboard\ResellerDashboardSalesSummaryService;
use Feeder\Core\Authorization\Menu\Menu;
use Feeder\Core\Authorization\Services\MenuService;
use Feeder\Core\Authorization\Services\PermissionService;
use Feeder\Core\Models\Company;
use Feeder\Core\Models\CourierReceiptImportRow;
use Feeder\Core\Models\Order;
use Feeder\Core\Models\User;
use Feeder\Core\Services\Settlement\ResellerEarningEligibilityEvaluator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ResellerDashboardSalesSummaryTest extends TestCase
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
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('reseller_company_id');
            $table->unsignedBigInteger('market_id');
            $table->unsignedBigInteger('currency_id');
            $table->string('currency_code_snapshot');
            $table->string('status');
            $table->decimal('customer_payable_amount', 15, 2);
        });
        Schema::create('shipments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('courier_service_id');
            $table->string('tracking_number')->nullable();
        });
        Schema::create('order_payment_submissions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->string('method');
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
        Schema::create('reseller_settlement_batches', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('market_id');
            $table->timestamp('voided_at')->nullable();
        });
        Schema::create('reseller_settlement_invoices', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('batch_id');
            $table->unsignedBigInteger('reseller_company_id');
            $table->unsignedBigInteger('currency_id');
            $table->string('currency_code_snapshot');
            $table->string('payment_status');
            $table->string('instruction_status');
            $table->timestamp('voided_at')->nullable();
        });
        Schema::create('reseller_settlement_invoice_lines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('invoice_id');
            $table->unsignedBigInteger('earning_obligation_id')->unique();
            $table->unsignedBigInteger('currency_id');
            $table->string('currency_code_snapshot');
            $table->decimal('company_commission_snapshot', 15, 2);
        });
        Schema::create('reseller_payments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('invoice_id');
        });

        DB::table('companies')->insert([['id' => 1], ['id' => 2]]);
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
            ['company_id' => 2, 'market_id' => 1],
            ['company_id' => 1, 'market_id' => 2],
        ]);
    }

    public function test_cod_requires_confirmed_consistent_delivery_and_is_counted_once_per_order(): void
    {
        $first = $this->order('100.25');
        $this->evidence($first, ['tracking_number' => " \tABC-1 ", 'normalized_tracking_number' => "\tABC-1 "]);
        $this->evidence($first, ['tracking_number' => " \tABC-1 ", 'normalized_tracking_number' => 'ABC-1']);
        $older = $this->order('25.50');
        $this->evidence($older, ['confirmed_at' => '2024-01-01 10:00:00']);

        foreach (['PENDING', 'CANCELLED', 'RETURNED', 'DISPATCHED'] as $status) {
            $this->evidence($this->order('1000.00', ['status' => $status]));
        }
        $this->order('1000.00');
        $this->evidence($this->order('1000.00'), ['import_status' => 'PREVIEWED']);
        $this->evidence($this->order('1000.00'), ['confirmed_at' => null]);
        $this->evidence($this->order('1000.00'), ['match_result' => 'AMBIGUOUS']);
        $this->evidence($this->order('1000.00'), ['normalized_tracking_number' => 'wrong']);
        $this->evidence($this->order('1000.00'), ['normalized_tracking_number' => 'abc-1', 'tracking_number' => 'ABC-1']);
        $this->evidence($this->order('1000.00'), ['courier_service_id' => 2]);
        $this->evidence($this->order('1000.00'), ['shipment_order_id' => $first]);
        $this->evidence($this->order('1000.00', ['reseller_company_id' => 2]));
        $this->evidence($this->order('1000.00', ['market_id' => 2, 'currency_id' => 2, 'currency_code_snapshot' => 'MYR']));

        $transfer = $this->order('1000.00');
        $this->evidence($transfer);
        DB::table('order_payment_submissions')->insert(['order_id' => $transfer, 'method' => 'BANK_TRANSFER']);

        $this->assertSame(
            ['cod' => 'LKR 125.75', 'company_earnings' => 'LKR 0.00'],
            app(ResellerDashboardSalesSummaryService::class)->summaryFor($this->actor(1))
        );
        $this->assertSame(
            ['cod' => 'LKR 1,000.00', 'company_earnings' => 'LKR 0.00'],
            app(ResellerDashboardSalesSummaryService::class)->summaryFor($this->actor(2))
        );
    }

    public function test_conflicting_confirmation_dates_make_the_cod_total_unavailable(): void
    {
        $ambiguous = $this->order('1000.00');
        $this->evidence($ambiguous);
        $this->evidence($ambiguous, ['confirmed_at' => '2025-01-02 10:00:00']);
        $this->invoice('PAID', '12.30');

        $this->assertSame(
            [
                'cod' => 'Unavailable (conflicting delivery confirmations)',
                'company_earnings' => 'LKR 12.30',
            ],
            app(ResellerDashboardSalesSummaryService::class)->summaryFor($this->actor(1))
        );
    }

    public function test_preloaded_delivery_evidence_matches_the_existing_resolver(): void
    {
        $orderId = $this->order('12.00');
        $this->evidence($orderId);
        $this->evidence($orderId);
        $order = Order::query()->with(['shipment', 'market'])->findOrFail($orderId);
        $rows = CourierReceiptImportRow::query()->with('import')->where('matched_order_id', $orderId)->get();
        $resolver = app(ResellerEarningEligibilityEvaluator::class);

        $existing = $resolver->resolveConfirmedDeliveryEvidence($order);
        $preloaded = $resolver->resolveConfirmedDeliveryEvidence($order, null, null, $rows);

        $this->assertSame('resolved', $existing['resolution']);
        $this->assertSame($existing['resolution'], $preloaded['resolution']);
        $this->assertSame($existing['row']->id, $preloaded['row']->id);
        $this->assertSame(2, $preloaded['candidate_count']);
    }

    public function test_cod_scans_in_chunks_without_querying_each_order(): void
    {
        $importId = DB::table('courier_receipt_imports')->insertGetId([
            'courier_service_id' => 1,
            'status' => 'CONFIRMED',
            'confirmed_at' => '2025-01-01 10:00:00',
        ]);
        for ($i = 1; $i <= 501; $i++) {
            $orderId = $this->order('1.00');
            $shipmentId = DB::table('shipments')->insertGetId([
                'order_id' => $orderId,
                'courier_service_id' => 1,
                'tracking_number' => 'TRACK-'.$i,
            ]);
            DB::table('courier_receipt_import_rows')->insert([
                'courier_receipt_import_id' => $importId,
                'matched_order_id' => $orderId,
                'matched_shipment_id' => $shipmentId,
                'normalized_tracking_number' => 'TRACK-'.$i,
                'match_result' => 'MATCHED',
            ]);
        }

        DB::connection()->enableQueryLog();
        $summary = app(ResellerDashboardSalesSummaryService::class)->summaryFor($this->actor(1));
        $queryCount = count(DB::getQueryLog());
        DB::connection()->disableQueryLog();

        $this->assertSame('LKR 501.00', $summary['cod']);
        $this->assertLessThan(20, $queryCount);
    }

    public function test_company_earnings_only_include_active_finalized_invoices_without_join_multiplication(): void
    {
        $cash = $this->invoice('PAID', '10.00');
        DB::table('reseller_payments')->insert([['invoice_id' => $cash], ['invoice_id' => $cash]]);
        $this->invoice('OFFSET_SETTLED', '10.00');
        $this->invoice('OFFSET_AND_PAID', '30.50');
        foreach (['UNPAID', 'PARTIALLY_PAID', 'PARTIALLY_OFFSET', 'PARTIAL_AND_OFFSET'] as $status) {
            $this->invoice($status, '1000.00');
        }
        $this->invoice('PAID', '1000.00', ['reseller_company_id' => 2]);
        $this->invoice('PAID', '1000.00', ['instruction_status' => 'VOIDED']);
        $this->invoice('PAID', '1000.00', ['voided_at' => '2026-01-01 00:00:00']);
        $this->invoice('PAID', '1000.00', [], ['voided_at' => '2026-01-01 00:00:00']);
        $this->invoice('PAID', '1000.00', [], ['market_id' => 2]);
        $this->invoice('PAID', '1000.00', [], [], ['currency_id' => 2, 'currency_code_snapshot' => 'MYR']);

        $this->assertSame(
            ['cod' => 'LKR 0.00', 'company_earnings' => 'LKR 50.50'],
            app(ResellerDashboardSalesSummaryService::class)->summaryFor($this->actor(1))
        );
        $this->assertSame(
            ['cod' => 'LKR 0.00', 'company_earnings' => 'LKR 1,000.00'],
            app(ResellerDashboardSalesSummaryService::class)->summaryFor($this->actor(2))
        );
    }

    public function test_empty_and_unavailable_market_states(): void
    {
        $service = app(ResellerDashboardSalesSummaryService::class);
        $this->assertSame(
            ['cod' => 'LKR 0.00', 'company_earnings' => 'LKR 0.00'],
            $service->summaryFor($this->actor(1))
        );

        DB::table('reseller_market_access')->where('company_id', 1)->where('market_id', 1)->delete();
        $this->assertSame(
            ['cod' => 'Unavailable', 'company_earnings' => 'Unavailable'],
            $service->summaryFor($this->actor(1))
        );
    }

    public function test_dashboard_renders_the_calculated_sales_card_without_sample_comparisons(): void
    {
        $this->evidence($this->order('123.45'));
        $this->invoice('PAID', '12.30');
        $actor = $this->actor(1);
        $this->actingAs($actor);
        $this->mock(MenuService::class)->shouldReceive('getForUser')->andReturn(new Menu);
        $this->mock(PermissionService::class)->shouldReceive('hasPermission')->andReturn(false);

        $html = view('pages.main.dashboard', [
            'salesSummary' => app(ResellerDashboardSalesSummaryService::class)->summaryFor($actor),
            'courierPerformance' => ['reason' => 'forbidden'],
        ])->render();
        $card = strstr($html, 'Total Sales Amount');
        $this->assertNotFalse($card);
        $card = strstr($card, 'Ongoing Introducer Bonus', true);
        $this->assertNotFalse($card);
        $this->assertStringContainsString('LKR 123.45', $card);
        $this->assertStringContainsString('Company Earnings: LKR 12.30', $card);
        $this->assertStringNotContainsString('1.25%', $card);
        $this->assertStringNotContainsString('84,127', $card);
    }

    private function actor(int $companyId): User
    {
        $actor = new User(['company_id' => $companyId]);
        $actor->setRelation('company', Company::query()->findOrFail($companyId));

        return $actor;
    }

    private function order(string $amount, array $attributes = []): int
    {
        return DB::table('orders')->insertGetId(array_merge([
            'reseller_company_id' => 1,
            'market_id' => 1,
            'currency_id' => 1,
            'currency_code_snapshot' => 'LKR',
            'status' => 'DELIVERED',
            'customer_payable_amount' => $amount,
        ], $attributes));
    }

    private function evidence(int $orderId, array $attributes = []): void
    {
        $shipmentId = DB::table('shipments')->where('order_id', $orderId)->value('id');
        if ($shipmentId === null || isset($attributes['shipment_order_id'])) {
            $shipmentId = DB::table('shipments')->insertGetId([
                'order_id' => $attributes['shipment_order_id'] ?? $orderId,
                'courier_service_id' => 1,
                'tracking_number' => $attributes['tracking_number'] ?? 'ABC-1',
            ]);
        }
        $importId = DB::table('courier_receipt_imports')->insertGetId([
            'courier_service_id' => $attributes['courier_service_id'] ?? 1,
            'status' => $attributes['import_status'] ?? 'CONFIRMED',
            'confirmed_at' => array_key_exists('confirmed_at', $attributes) ? $attributes['confirmed_at'] : '2025-01-01 10:00:00',
        ]);
        DB::table('courier_receipt_import_rows')->insert([
            'courier_receipt_import_id' => $importId,
            'matched_order_id' => $orderId,
            'matched_shipment_id' => $shipmentId,
            'normalized_tracking_number' => $attributes['normalized_tracking_number'] ?? 'ABC-1',
            'match_result' => $attributes['match_result'] ?? 'MATCHED',
        ]);
    }

    private function invoice(string $status, string $amount, array $invoice = [], array $batch = [], array $line = []): int
    {
        $batchId = DB::table('reseller_settlement_batches')->insertGetId(array_merge(['market_id' => 1], $batch));
        $invoiceId = DB::table('reseller_settlement_invoices')->insertGetId(array_merge([
            'batch_id' => $batchId,
            'reseller_company_id' => 1,
            'currency_id' => 1,
            'currency_code_snapshot' => 'LKR',
            'payment_status' => $status,
            'instruction_status' => 'ACTIVE',
        ], $invoice));
        DB::table('reseller_settlement_invoice_lines')->insert(array_merge([
            'invoice_id' => $invoiceId,
            'earning_obligation_id' => $invoiceId,
            'currency_id' => 1,
            'currency_code_snapshot' => 'LKR',
            'company_commission_snapshot' => $amount,
        ], $line));

        return $invoiceId;
    }
}
