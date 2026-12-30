<?php

namespace App\Services\Dashboard;

use Feeder\Core\Enums\CourierReceiptImportRowMatchResult;
use Feeder\Core\Enums\CourierReceiptImportStatus;
use Feeder\Core\Enums\OrderPaymentMethod;
use Feeder\Core\Enums\OrderStatus;
use Feeder\Core\Models\CourierReceiptImportRow;
use Feeder\Core\Models\Order;
use Feeder\Core\Models\ResellerSettlementInvoice;
use Feeder\Core\Models\ResellerSettlementInvoiceLine;
use Feeder\Core\Models\User;
use Feeder\Core\Services\Settlement\ResellerEarningEligibilityEvaluator;
use Feeder\Core\Support\CurrencyDisplay;
use Illuminate\Database\Eloquent\Builder;

class ResellerDashboardSalesSummaryService
{
    public function __construct(
        private readonly ResellerEarningEligibilityEvaluator $deliveryEvidence,
    ) {}

    /**
     * @return array{cod: string, company_earnings: string}
     */
    public function summaryFor(User $actor): array
    {
        $unavailable = ['cod' => 'Unavailable', 'company_earnings' => 'Unavailable'];
        $companyId = (int) $actor->company_id;
        $company = $actor->company;

        if ($companyId <= 0 || $company === null) {
            return $unavailable;
        }

        $market = $company->allowedMarkets()
            ->with('currency')
            ->where('markets.code', 'lk')
            ->where('markets.is_active', true)
            ->first();

        if ($market === null || strtoupper((string) $market->currency?->iso_code) !== 'LKR') {
            return $unavailable;
        }

        $cod = '0.00';
        $ambiguousDelivery = false;
        Order::query()
            ->where('reseller_company_id', $companyId)
            ->where('market_id', $market->id)
            ->where('currency_id', $market->currency_id)
            ->where('currency_code_snapshot', 'LKR')
            ->where('status', OrderStatus::DELIVERED->value)
            ->whereDoesntHave('paymentSubmissions', function (Builder $query): void {
                $query->where('method', OrderPaymentMethod::BANK_TRANSFER->value);
            })
            ->with('shipment')
            ->whereExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('courier_receipt_import_rows')
                    ->join('courier_receipt_imports', 'courier_receipt_imports.id', '=', 'courier_receipt_import_rows.courier_receipt_import_id')
                    ->whereColumn('courier_receipt_import_rows.matched_order_id', 'orders.id')
                    ->where('courier_receipt_import_rows.match_result', CourierReceiptImportRowMatchResult::MATCHED->value)
                    ->where('courier_receipt_imports.status', CourierReceiptImportStatus::CONFIRMED->value)
                    ->whereNotNull('courier_receipt_imports.confirmed_at');
            })
            ->chunkById(500, function ($orders) use (&$cod, &$ambiguousDelivery, $market): void {
                $rows = CourierReceiptImportRow::query()
                    ->with('import')
                    ->whereIn('matched_order_id', $orders->modelKeys())
                    ->where('match_result', CourierReceiptImportRowMatchResult::MATCHED->value)
                    ->whereHas('import', function (Builder $query): void {
                        $query->where('status', CourierReceiptImportStatus::CONFIRMED->value)
                            ->whereNotNull('confirmed_at');
                    })
                    ->orderBy('id')
                    ->get()
                    ->groupBy('matched_order_id');

                foreach ($orders as $order) {
                    $order->setRelation('market', $market);
                    $evidence = $this->deliveryEvidence->resolveConfirmedDeliveryEvidence(
                        $order,
                        null,
                        null,
                        $rows->get($order->id, collect()),
                    );

                    if ($evidence['resolution'] === 'ambiguous') {
                        $ambiguousDelivery = true;
                    } elseif ($evidence['resolution'] === 'resolved') {
                        $cod = bcadd($cod, (string) $order->customer_payable_amount, 2);
                    }
                }
            });

        $earnings = ResellerSettlementInvoiceLine::query()
            ->join('reseller_settlement_invoices as invoices', 'invoices.id', '=', 'reseller_settlement_invoice_lines.invoice_id')
            ->join('reseller_settlement_batches as batches', 'batches.id', '=', 'invoices.batch_id')
            ->where('invoices.reseller_company_id', $companyId)
            ->where('batches.market_id', $market->id)
            ->where('invoices.currency_id', $market->currency_id)
            ->where('invoices.currency_code_snapshot', 'LKR')
            ->whereColumn('reseller_settlement_invoice_lines.currency_id', 'invoices.currency_id')
            ->whereColumn('reseller_settlement_invoice_lines.currency_code_snapshot', 'invoices.currency_code_snapshot')
            ->where('invoices.instruction_status', ResellerSettlementInvoice::INSTRUCTION_STATUS_ACTIVE)
            ->whereNull('invoices.voided_at')
            ->whereNull('batches.voided_at')
            ->whereIn('invoices.payment_status', ResellerSettlementInvoice::finalizedPaymentStatuses())
            ->sum('reseller_settlement_invoice_lines.company_commission_snapshot');

        return [
            'cod' => $ambiguousDelivery
                ? 'Unavailable (conflicting delivery confirmations)'
                : CurrencyDisplay::formatAmount($market->currency, $cod),
            'company_earnings' => CurrencyDisplay::formatAmount($market->currency, (string) $earnings),
        ];
    }
}
