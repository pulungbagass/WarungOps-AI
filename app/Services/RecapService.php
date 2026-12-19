<?php

namespace App\Services;

use App\Models\Booth;
use App\Models\BoothExpense;
use App\Models\BoothStockOpname;
use App\Models\DailyBoothRecap;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class RecapService
{
    /**
     * Deterministically synchronize daily_booth_recaps for a booth on a given date.
     * Automatically sets iso_year_week (oW), day_of_week (1=Senin..7=Minggu),
     * and flips is_holiday = false whenever revenue > 0 or HPP > 0.
     */
    public function syncDailyRecap(Booth $booth, Carbon|string $date): DailyBoothRecap
    {
        $carbon = $date instanceof Carbon ? $date->copy() : Carbon::parse($date);
        $dateString = $carbon->toDateString();

        $paidAgg = Transaction::where('booth_id', $booth->id)
            ->whereDate('created_at', $dateString)
            ->where('payment_status', 'paid')
            ->selectRaw('COUNT(*) AS trx_count, COALESCE(SUM(grand_total), 0) AS revenue')
            ->first();

        // Both paid and hold_unpaid deducted stock, so HPP used includes both non-voided statuses
        $hppAgg = Transaction::where('booth_id', $booth->id)
            ->whereDate('created_at', $dateString)
            ->whereIn('payment_status', ['paid', 'hold_unpaid'])
            ->selectRaw('COALESCE(SUM(total_hpp), 0) AS hpp_used')
            ->first();

        $expenseSum = (float) BoothExpense::where('booth_id', $booth->id)
            ->whereDate('expense_date', $dateString)
            ->sum('amount');

        // Selisih stok fisik (stok opname): positif = susut/kerugian, negatif = surplus.
        $varianceSum = (float) BoothStockOpname::where('booth_id', $booth->id)
            ->whereDate('opname_date', $dateString)
            ->sum('variance_cost');

        $totalTransactions = (int) ($paidAgg->trx_count ?? 0);
        $totalRevenue = round((float) ($paidAgg->revenue ?? 0), 2);
        $totalHppUsed = round((float) ($hppAgg->hpp_used ?? 0), 2);
        $totalExpense = round($expenseSum, 2);
        $stockVarianceCost = round($varianceSum, 2);
        $netProfit = round($totalRevenue - $totalHppUsed - $totalExpense - $stockVarianceCost, 2);

        $isHoliday = ($totalRevenue == 0.0 && $totalHppUsed == 0.0);

        return DailyBoothRecap::updateOrCreate(
            [
                'booth_id' => $booth->id,
                'recap_date' => $dateString,
            ],
            [
                'iso_year_week' => (int) $carbon->format('oW'),
                'day_of_week' => (int) $carbon->isoWeekday(),
                'is_holiday' => $isHoliday,
                'total_transactions' => $totalTransactions,
                'total_revenue' => $totalRevenue,
                'total_hpp_used' => $totalHppUsed,
                'total_operational_expense' => $totalExpense,
                'stock_variance_cost' => $stockVarianceCost,
                'net_profit' => $netProfit,
            ]
        );
    }

    /**
     * Build a complete Monday-to-Sunday (1..7) weekly recap for a single booth or consolidated owner booths.
     *
     * @return array{iso_year_week: int, week_label: string, days: array<int, array<string, mixed>>, totals: array<string, float|int>}
     */
    public function getWeeklyRecap(int $ownerId, ?int $boothId = null, ?int $isoYearWeek = null): array
    {
        $now = now();
        $targetYearWeek = $isoYearWeek ?: (int) $now->format('oW');

        $isoYear = (int) substr((string) $targetYearWeek, 0, 4);
        $isoWeek = (int) substr((string) $targetYearWeek, 4, 2);

        $monday = Carbon::now()->setISODate($isoYear, $isoWeek, 1)->startOfDay();
        $sunday = $monday->copy()->addDays(6);

        $boothIds = $boothId
            ? [$boothId]
            : Booth::where('owner_id', $ownerId)->pluck('id')->all();

        $records = empty($boothIds)
            ? collect()
            : DailyBoothRecap::whereIn('booth_id', $boothIds)
                ->where('iso_year_week', $targetYearWeek)
                ->get()
                ->groupBy('day_of_week');

        $dayNames = [
            1 => 'Senin',
            2 => 'Selasa',
            3 => 'Rabu',
            4 => 'Kamis',
            5 => 'Jumat',
            6 => 'Sabtu',
            7 => 'Minggu',
        ];

        $days = [];
        $totals = [
            'transactions' => 0,
            'revenue' => 0.0,
            'hpp' => 0.0,
            'expense' => 0.0,
            'variance' => 0.0,
            'net_profit' => 0.0,
            'active_days' => 0,
        ];

        for ($dow = 1; $dow <= 7; $dow++) {
            $date = $monday->copy()->addDays($dow - 1);
            /** @var Collection $dayGroup */
            $dayGroup = $records->get($dow, collect());

            $trx = (int) $dayGroup->sum('total_transactions');
            $rev = round((float) $dayGroup->sum('total_revenue'), 2);
            $hpp = round((float) $dayGroup->sum('total_hpp_used'), 2);
            $exp = round((float) $dayGroup->sum('total_operational_expense'), 2);
            $var = round((float) $dayGroup->sum('stock_variance_cost'), 2);
            $net = round((float) $dayGroup->sum('net_profit'), 2);
            $isHoliday = ($rev == 0.0 && $hpp == 0.0);

            if (! $isHoliday) {
                $totals['active_days']++;
            }
            $totals['transactions'] += $trx;
            $totals['revenue'] += $rev;
            $totals['hpp'] += $hpp;
            $totals['expense'] += $exp;
            $totals['variance'] += $var;
            $totals['net_profit'] += $net;

            $days[] = [
                'day_of_week' => $dow,
                'day_name' => $dayNames[$dow],
                'date' => $date->toDateString(),
                'date_label' => $date->translatedFormat('d M'),
                'is_holiday' => $isHoliday,
                'total_transactions' => $trx,
                'total_revenue' => $rev,
                'total_hpp_used' => $hpp,
                'total_operational_expense' => $exp,
                'stock_variance_cost' => $var,
                'net_profit' => $net,
            ];
        }

        return [
            'iso_year_week' => $targetYearWeek,
            'week_label' => sprintf('Minggu %02d (%s – %s %s)', $isoWeek, $monday->format('d M'), $sunday->format('d M'), $sunday->format('Y')),
            'days' => $days,
            'totals' => $totals,
        ];
    }
}
