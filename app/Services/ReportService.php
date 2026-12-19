<?php

namespace App\Services;

use App\Models\Booth;
use App\Models\BoothExpense;
use App\Models\BoothStockOpname;
use App\Models\DailyBoothRecap;
use App\Models\TransactionItem;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Agregasi deterministik untuk grafik tren dashboard serta laporan PDF/Excel.
 * Seluruh angka bersumber dari tabel rekap & transaksi (bukan dari AI).
 */
class ReportService
{
    public const EXPENSE_LABELS = [
        'gas_fuel' => 'Gas / BBM',
        'packaging' => 'Kemasan',
        'ice_water' => 'Es & Air',
        'emergency_ingredient' => 'Bahan Darurat',
        'retribution_other' => 'Retribusi / Lainnya',
    ];

    /**
     * @return array{mode: string, from: Carbon, to: Carbon, label: string}
     */
    public function resolveRange(?string $mode, ?int $isoYearWeek = null): array
    {
        $mode = in_array($mode, ['7', '14', '30'], true) ? $mode : 'week';

        if ($mode === 'week') {
            $target = $isoYearWeek ?: (int) now()->format('oW');
            $year = (int) substr((string) $target, 0, 4);
            $week = (int) substr((string) $target, 4, 2);
            $from = Carbon::now()->setISODate($year, max(1, min(53, $week)), 1)->startOfDay();
            $to = $from->copy()->addDays(6)->startOfDay();
            $label = sprintf('Minggu %02d (%s – %s %s)', $week, $from->translatedFormat('d M'), $to->translatedFormat('d M'), $to->format('Y'));

            return compact('mode', 'from', 'to', 'label');
        }

        $days = (int) $mode;
        $to = now()->startOfDay();
        $from = $to->copy()->subDays($days - 1);
        $label = sprintf('%d Hari Terakhir (%s – %s %s)', $days, $from->translatedFormat('d M'), $to->translatedFormat('d M'), $to->format('Y'));

        return compact('mode', 'from', 'to', 'label');
    }

    /**
     * @return array<int, int>
     */
    public function boothIdsFor(int $ownerId, ?int $boothId): array
    {
        $query = Booth::where('owner_id', $ownerId);
        if ($boothId) {
            $query->where('id', $boothId);
        }

        return $query->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    /**
     * Data deret waktu per hari (nol diisi untuk hari tanpa rekap).
     *
     * @return array<string, mixed>
     */
    public function trend(int $ownerId, ?int $boothId, Carbon $from, Carbon $to): array
    {
        $boothIds = $this->boothIdsFor($ownerId, $boothId);

        $recaps = empty($boothIds)
            ? collect()
            : DailyBoothRecap::whereIn('booth_id', $boothIds)
                ->whereBetween('recap_date', [$from->toDateString(), $to->toDateString()])
                ->get()
                ->groupBy(fn (DailyBoothRecap $r): string => $r->recap_date->toDateString());

        $series = ['labels' => [], 'dates' => [], 'revenue' => [], 'hpp' => [], 'expense' => [], 'variance' => [], 'net_profit' => []];
        $cursor = $from->copy();

        while ($cursor->lte($to)) {
            $key = $cursor->toDateString();
            $group = $recaps->get($key, collect());

            $series['labels'][] = $cursor->translatedFormat('D d/m');
            $series['dates'][] = $key;
            $series['revenue'][] = round((float) $group->sum('total_revenue'), 2);
            $series['hpp'][] = round((float) $group->sum('total_hpp_used'), 2);
            $series['expense'][] = round((float) $group->sum('total_operational_expense'), 2);
            $series['variance'][] = round((float) $group->sum('stock_variance_cost'), 2);
            $series['net_profit'][] = round((float) $group->sum('net_profit'), 2);

            $cursor->addDay();
        }

        return $series;
    }

    /**
     * Data lengkap untuk laporan eksekutif (PDF / Excel).
     *
     * @return array<string, mixed>
     */
    public function buildReport(int $ownerId, ?int $boothId, Carbon $from, Carbon $to, string $periodLabel, string $ownerName = ''): array
    {
        $boothIds = $this->boothIdsFor($ownerId, $boothId);
        $booths = empty($boothIds) ? collect() : Booth::whereIn('id', $boothIds)->orderBy('code')->get()->keyBy('id');
        $fromStr = $from->toDateString();
        $toStr = $to->toDateString();

        $recaps = empty($boothIds)
            ? collect()
            : DailyBoothRecap::whereIn('booth_id', $boothIds)
                ->whereBetween('recap_date', [$fromStr, $toStr])
                ->orderBy('recap_date')
                ->get();

        $dayNames = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];
        $byDate = $recaps->groupBy(fn (DailyBoothRecap $r): string => $r->recap_date->toDateString());

        $days = [];
        $cursor = $from->copy();
        while ($cursor->lte($to)) {
            $g = $byDate->get($cursor->toDateString(), collect());
            $revenue = round((float) $g->sum('total_revenue'), 2);
            $hpp = round((float) $g->sum('total_hpp_used'), 2);
            $days[] = [
                'date' => $cursor->toDateString(),
                'date_label' => $cursor->translatedFormat('d M Y'),
                'day_name' => $dayNames[$cursor->isoWeekday()],
                'transactions' => (int) $g->sum('total_transactions'),
                'revenue' => $revenue,
                'hpp' => $hpp,
                'expense' => round((float) $g->sum('total_operational_expense'), 2),
                'variance' => round((float) $g->sum('stock_variance_cost'), 2),
                'net_profit' => round((float) $g->sum('net_profit'), 2),
                'is_holiday' => ($revenue == 0.0 && $hpp == 0.0),
            ];
            $cursor->addDay();
        }

        $sum = fn (string $key): float => round(array_sum(array_column($days, $key)), 2);
        $totals = [
            'transactions' => (int) array_sum(array_column($days, 'transactions')),
            'revenue' => $sum('revenue'),
            'hpp' => $sum('hpp'),
            'expense' => $sum('expense'),
            'variance' => $sum('variance'),
            'net_profit' => $sum('net_profit'),
            'active_days' => count(array_filter($days, fn (array $d): bool => ! $d['is_holiday'])),
        ];
        $totals['gross_profit'] = round($totals['revenue'] - $totals['hpp'], 2);
        $totals['net_margin_pct'] = $totals['revenue'] > 0 ? round($totals['net_profit'] / $totals['revenue'] * 100, 1) : 0.0;
        $totals['avg_ticket'] = $totals['transactions'] > 0 ? round($totals['revenue'] / $totals['transactions'], 0) : 0.0;

        $boothRows = [];
        foreach ($booths as $id => $booth) {
            $g = $recaps->where('booth_id', $id);
            $rev = round((float) $g->sum('total_revenue'), 2);
            $boothRows[] = [
                'code' => $booth->code,
                'name' => $booth->name,
                'transactions' => (int) $g->sum('total_transactions'),
                'revenue' => $rev,
                'hpp' => round((float) $g->sum('total_hpp_used'), 2),
                'expense' => round((float) $g->sum('total_operational_expense'), 2),
                'variance' => round((float) $g->sum('stock_variance_cost'), 2),
                'net_profit' => round((float) $g->sum('net_profit'), 2),
            ];
        }

        $topMenus = empty($boothIds)
            ? []
            : TransactionItem::query()
                ->join('transactions', 'transactions.id', '=', 'transaction_items.transaction_id')
                ->whereIn('transactions.booth_id', $boothIds)
                ->where('transactions.payment_status', 'paid')
                ->whereBetween(DB::raw('DATE(transactions.created_at)'), [$fromStr, $toStr])
                ->groupBy('transaction_items.menu_name_snapshot')
                ->selectRaw('transaction_items.menu_name_snapshot AS menu_name, SUM(transaction_items.quantity) AS qty_sold, SUM(transaction_items.subtotal) AS revenue, SUM((transaction_items.final_unit_price - transaction_items.final_unit_hpp) * transaction_items.quantity) AS gross_margin')
                ->orderByDesc('qty_sold')
                ->limit(10)
                ->get()
                ->map(fn ($r): array => [
                    'menu_name' => $r->menu_name,
                    'qty_sold' => (int) $r->qty_sold,
                    'revenue' => round((float) $r->revenue, 2),
                    'gross_margin' => round((float) $r->gross_margin, 2),
                ])->all();

        $expenseRows = empty($boothIds)
            ? collect()
            : BoothExpense::with('booth')
                ->whereIn('booth_id', $boothIds)
                ->whereBetween('expense_date', [$fromStr, $toStr])
                ->orderBy('expense_date')
                ->get();

        $expenseByCategory = [];
        foreach (self::EXPENSE_LABELS as $key => $label) {
            $g = $expenseRows->where('category', $key);
            if ($g->isNotEmpty()) {
                $expenseByCategory[] = ['category' => $label, 'count' => $g->count(), 'amount' => round((float) $g->sum('amount'), 2)];
            }
        }

        $expenseDetails = $expenseRows->take(300)->map(fn (BoothExpense $e): array => [
            'date' => $e->expense_date->translatedFormat('d M Y'),
            'booth' => $e->booth?->code,
            'category' => self::EXPENSE_LABELS[$e->category] ?? $e->category,
            'title' => $e->title,
            'amount' => round((float) $e->amount, 2),
        ])->values()->all();

        $varianceRows = empty($boothIds)
            ? []
            : BoothStockOpname::with(['ingredient.baseUnit', 'booth'])
                ->whereIn('booth_id', $boothIds)
                ->whereBetween('opname_date', [$fromStr, $toStr])
                ->where('variance_cost', '!=', 0)
                ->orderByDesc('variance_cost')
                ->limit(100)
                ->get()
                ->map(fn (BoothStockOpname $o): array => [
                    'date' => $o->opname_date->translatedFormat('d M Y'),
                    'booth' => $o->booth?->code,
                    'ingredient' => $o->ingredient?->name,
                    'variance_base' => (float) $o->variance_base,
                    'unit' => $o->ingredient?->baseUnit?->symbol,
                    'variance_cost' => round((float) $o->variance_cost, 2),
                    'reason' => $o->reason,
                ])->all();

        return [
            'owner_name' => $ownerName,
            'scope' => $boothId && $booths->count() === 1 ? $booths->first()->name.' ('.$booths->first()->code.')' : 'Konsolidasi Semua Booth',
            'period_label' => $periodLabel,
            'from' => $fromStr,
            'to' => $toStr,
            'generated_at' => now()->translatedFormat('d F Y H:i'),
            'totals' => $totals,
            'days' => $days,
            'booths' => $boothRows,
            'top_menus' => $topMenus,
            'expense_by_category' => $expenseByCategory,
            'expense_details' => $expenseDetails,
            'variance_rows' => $varianceRows,
        ];
    }
}
