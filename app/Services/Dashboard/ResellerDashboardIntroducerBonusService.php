<?php

namespace App\Services\Dashboard;

use Feeder\Core\Enums\UserType;
use Feeder\Core\Models\IntroducerBonusMonthlyBatch;
use Feeder\Core\Models\User;
use Feeder\Core\Support\CurrencyDisplay;
use Illuminate\Support\Facades\DB;

class ResellerDashboardIntroducerBonusService
{
    /**
     * @return array{amount: string, orders: int|null, notice: string}
     */
    public function summaryFor(User $actor): array
    {
        $unavailable = [
            'amount' => 'Unavailable',
            'orders' => null,
            'notice' => 'Introducer bonus information is unavailable.',
        ];
        $company = $actor->company;
        $userType = $actor->user_type instanceof UserType
            ? $actor->user_type->value
            : (string) $actor->user_type;

        if (
            (int) $actor->id <= 0
            || (int) $actor->company_id <= 0
            || $company === null
            || (int) $company->id !== (int) $actor->company_id
            || (int) $company->owner_user_id !== (int) $actor->id
            || $userType !== UserType::OWNER->value
            || ! $company->isResellerCompany()
        ) {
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

        $lines = DB::table('introducer_bonus_lines as lines')
            ->join('introducer_bonus_monthly_batches as batches', 'batches.id', '=', 'lines.batch_id')
            ->leftJoin('introducer_bonus_payments as payments', 'payments.batch_id', '=', 'batches.id')
            ->where('lines.introducer_user_id', $actor->id)
            ->where('batches.market_id', $market->id)
            ->orderBy('lines.order_id')
            ->orderBy('lines.id')
            ->select([
                'lines.order_id',
                'lines.amount',
                'lines.currency_code_snapshot as line_currency',
                'batches.id as batch_id',
                'batches.status',
                'batches.currency_id as batch_currency_id',
                'batches.currency_code_snapshot as batch_currency',
                'batches.payable_total',
                'payments.id as payment_id',
                'payments.amount as payment_amount',
                'payments.currency_id as payment_currency_id',
                'payments.currency_code_snapshot as payment_currency',
            ])
            ->cursor();

        $amount = '0.00';
        $orderCount = 0;
        $previous = null;

        foreach ($lines as $line) {
            $paid = $line->status === IntroducerBonusMonthlyBatch::STATUS_PAID;
            $generated = $line->status === IntroducerBonusMonthlyBatch::STATUS_GENERATED;
            $hasPayment = $line->payment_id !== null;

            if (
                (! $paid && ! $generated)
                || $paid !== $hasPayment
                || (int) $line->batch_currency_id !== (int) $market->currency_id
                || strtoupper((string) $line->batch_currency) !== 'LKR'
                || strtoupper((string) $line->line_currency) !== 'LKR'
                || bccomp((string) $line->amount, '0', 2) < 0
                || ($hasPayment && (
                    (int) $line->payment_currency_id !== (int) $market->currency_id
                    || strtoupper((string) $line->payment_currency) !== 'LKR'
                    || bccomp((string) $line->payment_amount, (string) $line->payable_total, 2) !== 0
                ))
            ) {
                return $this->inconsistentSummary();
            }

            if ($previous !== null && (int) $previous->order_id === (int) $line->order_id) {
                if (
                    (int) $previous->batch_id !== (int) $line->batch_id
                    || bccomp((string) $previous->amount, (string) $line->amount, 2) !== 0
                ) {
                    return $this->inconsistentSummary();
                }

                continue;
            }

            $previous = $line;
            if ($generated && bccomp((string) $line->amount, '0', 2) > 0) {
                $amount = bcadd($amount, (string) $line->amount, 2);
                $orderCount++;
            }
        }

        return [
            'amount' => CurrencyDisplay::formatAmount($market->currency, $amount),
            'orders' => $orderCount,
            'notice' => 'Recorded unpaid batches only; ungenerated months are not included.',
        ];
    }

    /**
     * @return array{amount: string, orders: null, notice: string}
     */
    private function inconsistentSummary(): array
    {
        return [
            'amount' => 'Unavailable',
            'orders' => null,
            'notice' => 'Bonus ledger records are inconsistent; contact support.',
        ];
    }
}
