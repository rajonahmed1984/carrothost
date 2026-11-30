<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\Payment;
use App\Models\RegistrarCharge;
use App\Models\ServerCost;
use App\Support\Currency;
use Carbon\CarbonImmutable;

/**
 * Overall business income, expenses and net profit, broken down by month and by year in BDT.
 *
 * Income is real cash received from gateway/manual payments less cash refunds sent back
 * (credit applications and MASSPAY bundle child payments are excluded so cash is never counted twice).
 *
 * Expenses combine:
 *  - Hosting server monthly bills (ServerProfit)
 *  - VPS monthly costs for running VPS services (VpsProfit)
 *  - Domain registrar costs / estimates (RegistrarLedger)
 *  - Gateway fees on payments
 *  - Manual business expenses (Expense)
 */
class IncomeExpenseReport
{
    public function __construct(
        private readonly ServerProfit $servers,
        private readonly VpsProfit $vps,
        private readonly RegistrarLedger $registrars,
    ) {}

    /**
     * Builds the monthly and yearly income-expense-profit report for [$from, $to].
     */
    public function report(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $from = $from->startOfMonth();
        $to = $to->startOfMonth();
        $end = $to->addMonth();

        $months = [];
        for ($m = $from; $m <= $to; $m = $m->addMonth()) {
            $months[] = $m->format('Y-m');
        }

        // Collect income & gateway fees from real cash payments (in BDT).
        $payments = Payment::query()
            ->where(fn ($q) => $q->where('gateway', '!=', 'credit')->orWhereNull('gateway'))
            ->where(fn ($q) => $q->where('transaction_id', 'not like', 'MASSPAY-%')->orWhereNull('transaction_id'))
            ->where('created_at', '>=', $from->toDateTimeString())
            ->where('created_at', '<', $end->toDateTimeString())
            ->get(['created_at', 'amount', 'fee', 'currency']);

        $grossByMonth = [];
        $refundsByMonth = [];
        $feesByMonth = [];

        foreach ($payments as $payment) {
            $ym = $payment->created_at->format('Y-m');
            $amt = Currency::toBase($payment->amount, $payment->currency);
            if ($amt >= 0) {
                $grossByMonth[$ym] = ($grossByMonth[$ym] ?? 0.0) + $amt;
            } else {
                $refundsByMonth[$ym] = ($refundsByMonth[$ym] ?? 0.0) + abs($amt);
            }

            $fee = Currency::toBase($payment->fee, $payment->currency);
            if ($fee > 0) {
                $feesByMonth[$ym] = ($feesByMonth[$ym] ?? 0.0) + $fee;
            }
        }

        // Automated product/infrastructure costs per month (already in BDT).
        $serverReport = $this->servers->report($from, $to, true);
        $vpsReport = $this->vps->report($from, $to, true);
        $registrarReport = $this->registrars->report($from, $to);

        // Manual / custom business expenses per month (in BDT).
        $customExpenses = Expense::query()
            ->where('incurred_on', '>=', $from->toDateString())
            ->where('incurred_on', '<', $end->toDateString())
            ->orderByDesc('incurred_on')
            ->orderByDesc('id')
            ->get();

        $otherByMonth = [];
        foreach ($customExpenses as $expense) {
            $ym = $expense->incurred_on->format('Y-m');
            $otherByMonth[$ym] = ($otherByMonth[$ym] ?? 0.0) + Currency::toBase($expense->amount, $expense->currency);
        }

        $monthlyRows = [];
        $yearlyBuckets = [];

        foreach ($months as $ym) {
            $gross = self::fmt($grossByMonth[$ym] ?? 0.0);
            $refunds = self::fmt($refundsByMonth[$ym] ?? 0.0);
            $income = bcsub($gross, $refunds, 2);

            $serverCost = self::fmt($serverReport['totals'][$ym]['cost'] ?? 0);
            $vpsCost = self::fmt($vpsReport['totals'][$ym]['cost'] ?? 0);
            $domainCost = self::fmt($registrarReport['totals'][$ym]['cost'] ?? 0);
            $gatewayFees = self::fmt($feesByMonth[$ym] ?? 0.0);
            $otherCost = self::fmt($otherByMonth[$ym] ?? 0.0);

            $expenseTotal = bcadd(
                bcadd(bcadd($serverCost, $vpsCost, 2), bcadd($domainCost, $gatewayFees, 2), 2),
                $otherCost,
                2,
            );
            $profit = bcsub($income, $expenseTotal, 2);

            $row = [
                'month' => $ym,
                'gross_income' => $gross,
                'refunds' => $refunds,
                'income' => $income,
                'expenses' => [
                    'servers' => $serverCost,
                    'vps' => $vpsCost,
                    'domains' => $domainCost,
                    'gateway_fees' => $gatewayFees,
                    'other' => $otherCost,
                    'total' => $expenseTotal,
                ],
                'profit' => $profit,
                'margin' => self::margin($income, $profit),
            ];
            $monthlyRows[] = $row;

            $year = substr($ym, 0, 4);
            $yearlyBuckets[$year] ??= [
                'year' => $year,
                'months_count' => 0,
                'gross_income' => '0.00',
                'refunds' => '0.00',
                'income' => '0.00',
                'expenses' => [
                    'servers' => '0.00',
                    'vps' => '0.00',
                    'domains' => '0.00',
                    'gateway_fees' => '0.00',
                    'other' => '0.00',
                    'total' => '0.00',
                ],
                'profit' => '0.00',
                'margin' => null,
            ];

            $yearlyBuckets[$year]['months_count']++;
            $this->accumulate($yearlyBuckets[$year], $row);
        }

        $yearlyRows = array_values(array_map(function (array $y) {
            $y['margin'] = self::margin($y['income'], $y['profit']);

            return $y;
        }, $yearlyBuckets));

        $totals = [
            'gross_income' => '0.00',
            'refunds' => '0.00',
            'income' => '0.00',
            'expenses' => [
                'servers' => '0.00',
                'vps' => '0.00',
                'domains' => '0.00',
                'gateway_fees' => '0.00',
                'other' => '0.00',
                'total' => '0.00',
            ],
            'profit' => '0.00',
            'margin' => null,
        ];
        foreach ($monthlyRows as $row) {
            $this->accumulate($totals, $row);
        }
        $totals['margin'] = self::margin($totals['income'], $totals['profit']);

        return [
            'from' => $from->format('Y-m'),
            'to' => $to->format('Y-m'),
            'months' => $monthlyRows,
            'years' => $yearlyRows,
            'totals' => $totals,
            'available_years' => $this->availableYears(),
            'notes' => [
                'missing_vps_cost' => (int) ($vpsReport['missing_cost'] ?? 0),
                'estimated_domain_cost' => round((float) ($registrarReport['grand']['estimated'] ?? 0), 2),
            ],
        ];
    }

    /** Earliest and latest years across payments, costs and expenses so the UI can populate a year picker. */
    public function availableYears(): array
    {
        $now = CarbonImmutable::now();
        $dates = array_filter([
            Payment::min('created_at'),
            ServerCost::min('starts_on'),
            RegistrarCharge::min('charged_at'),
            Expense::min('incurred_on'),
        ]);

        $minYear = $dates ? (int) CarbonImmutable::parse(min($dates))->year : $now->year;
        $minYear = max($minYear, $now->year - 10);
        $maxYear = $now->year;

        $years = [];
        for ($y = $maxYear; $y >= $minYear; $y--) {
            $years[] = (string) $y;
        }

        return $years;
    }

    public function earliestMonth(): CarbonImmutable
    {
        $now = CarbonImmutable::now()->startOfMonth();
        $dates = array_filter([
            Payment::min('created_at'),
            ServerCost::min('starts_on'),
            RegistrarCharge::min('charged_at'),
            Expense::min('incurred_on'),
        ]);

        if (! $dates) {
            return $now->startOfYear();
        }

        $earliest = CarbonImmutable::parse(min($dates))->startOfYear();
        $floor = $now->subYears(9)->startOfYear();

        return $earliest->lt($floor) ? $floor : $earliest;
    }

    private function accumulate(array &$target, array $row): void
    {
        foreach (['gross_income', 'refunds', 'income', 'profit'] as $k) {
            $target[$k] = bcadd($target[$k], $row[$k], 2);
        }
        foreach (['servers', 'vps', 'domains', 'gateway_fees', 'other', 'total'] as $k) {
            $target['expenses'][$k] = bcadd($target['expenses'][$k], $row['expenses'][$k], 2);
        }
    }

    private static function margin(string $income, string $profit): ?float
    {
        return bccomp($income, '0', 2) > 0 ? round((float) $profit / (float) $income * 100, 1) : null;
    }

    private static function fmt(float|int|string $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
