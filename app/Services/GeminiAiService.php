<?php

namespace App\Services;

use App\Ai\Agents\DailyBriefingAgent;
use App\Ai\Agents\StockParRecommenderAgent;
use App\Models\AiDailyBriefing;
use App\Models\Booth;
use App\Models\BoothExpense;
use App\Models\BoothStock;
use App\Models\BoothStockOpname;
use App\Models\DailyBoothRecap;
use App\Models\Ingredient;
use App\Models\TransactionItem;
use App\Models\TransactionItemModifier;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class GeminiAiService
{
    public function __construct(
        protected UnitConversionService $unitConversion
    ) {}

    /**
     * Feature B — Field Stock & Prep Recommender:
     * Analyzes 14–30 days of daily_booth_recaps & transaction item velocity via Gemini 2.5 Flash
     * structured JSON output, updating booth_stocks.ai_suggested_par_base.
     *
     * @return array{recommendations: array<int, array<string, mixed>>, summary_note: string, used_fallback: bool}
     */
    public function recommendParLevels(Booth $booth): array
    {
        $since = now()->subDays(21)->startOfDay();

        $boothStocks = BoothStock::with(['ingredient.baseUnit', 'ingredient.displayUnit'])
            ->where('booth_id', $booth->id)
            ->get();

        if ($boothStocks->isEmpty()) {
            return [
                'recommendations' => [],
                'summary_note' => 'Booth ini belum memiliki daftar stok bahan untuk dianalisis.',
                'used_fallback' => true,
            ];
        }

        // Compute deterministic 21-day usage per ingredient for this booth
        $recipeUsage = DB::table('transaction_items AS ti')
            ->join('transactions AS t', 't.id', '=', 'ti.transaction_id')
            ->join('menu_recipes AS mr', 'mr.menu_id', '=', 'ti.menu_id')
            ->where('t.booth_id', $booth->id)
            ->whereIn('t.payment_status', ['paid', 'hold_unpaid'])
            ->where('t.created_at', '>=', $since)
            ->groupBy('mr.ingredient_id')
            ->selectRaw('mr.ingredient_id, SUM(mr.quantity_base * ti.quantity) AS total_used_base')
            ->pluck('total_used_base', 'mr.ingredient_id');

        $recapRows = DailyBoothRecap::where('booth_id', $booth->id)
            ->where('recap_date', '>=', $since->toDateString())
            ->orderBy('recap_date')
            ->get(['recap_date', 'day_of_week', 'is_holiday', 'total_transactions', 'total_revenue']);

        $activeDays = max(1, $recapRows->where('is_holiday', false)->count());

        $itemsPayload = $boothStocks->map(function (BoothStock $bs) use ($recipeUsage, $activeDays): array {
            $used21d = (float) ($recipeUsage->get($bs->ingredient_id, 0.0));
            $avgDaily = round($used21d / $activeDays, 2);

            return [
                'ingredient_id' => $bs->ingredient_id,
                'name' => $bs->ingredient->name,
                'base_unit' => $bs->ingredient->baseUnit?->symbol ?? 'unit',
                'current_stock_base' => (float) $bs->current_stock_base,
                'current_par_base' => (float) $bs->target_par_level_base,
                'used_last_21_days_base' => $used21d,
                'avg_daily_usage_base' => $avgDaily,
            ];
        })->values()->all();

        $prompt = json_encode([
            'booth' => [
                'name' => $booth->name,
                'code' => $booth->code,
                'business_mode' => $booth->business_mode,
                'active_operating_days_21d' => $activeDays,
            ],
            'daily_recaps_summary' => $recapRows->toArray(),
            'ingredients' => $itemsPayload,
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        $usedFallback = false;
        $recommendations = [];
        $summaryNote = '';

        $textModel = config('ai.providers.gemini.models.text.default', 'gemini-3-flash-preview');

        try {
            if (filled(config('ai.providers.gemini.key'))) {
                $response = (new StockParRecommenderAgent)->prompt(
                    "Analisis data penggunaan bahan berikut dan berikan rekomendasi suggested_par_base untuk setiap ingredient_id:\n\n".$prompt,
                    provider: \Laravel\Ai\Enums\Lab::Gemini,
                    model: $textModel
                );

                $recommendations = $response['recommendations'] ?? [];
                $summaryNote = (string) ($response['summary_note'] ?? '');
            } else {
                $usedFallback = true;
            }
        } catch (Throwable $e) {
            Log::warning('Gemini StockParRecommender failed, using deterministic fallback.', ['error' => $e->getMessage()]);
            $usedFallback = true;
        }

        // Deterministic fallback if API unavailable or empty response
        if ($usedFallback || empty($recommendations)) {
            $usedFallback = true;
            $recommendations = array_map(function (array $item): array {
                $avgDaily = (float) $item['avg_daily_usage_base'];
                $suggested = $avgDaily > 0
                    ? round($avgDaily * 1.75, 2)
                    : max((float) $item['current_par_base'], 1.0);

                return [
                    'ingredient_id' => $item['ingredient_id'],
                    'suggested_par_base' => $suggested,
                    'reason' => $avgDaily > 0
                        ? "Rata-rata pemakaian harian {$avgDaily} {$item['base_unit']}; buffer 1.75x disarankan untuk antisipasi lonjakan akhir pekan."
                        : 'Belum ada histori pemakaian 21 hari; pertahankan par level saat ini.',
                ];
            }, $itemsPayload);

            $summaryNote = 'Rekomendasi dihitung secara deterministik berdasarkan rata-rata pemakaian harian 21 hari terakhir dengan buffer 1.75x.';
        }

        $recMap = collect($recommendations)->keyBy('ingredient_id');
        $enriched = [];

        foreach ($boothStocks as $bs) {
            $rec = $recMap->get($bs->ingredient_id);
            if ($rec) {
                $suggestedBase = round(max(0.0, (float) $rec['suggested_par_base']), 4);
                $bs->update(['ai_suggested_par_base' => $suggestedBase]);

                $enriched[] = [
                    'booth_stock_id' => $bs->id,
                    'ingredient_id' => $bs->ingredient_id,
                    'ingredient_name' => $bs->ingredient->name,
                    'current_par_display' => $this->unitConversion->formatDisplay($bs->ingredient, (float) $bs->target_par_level_base),
                    'suggested_par_base' => $suggestedBase,
                    'suggested_par_display' => $this->unitConversion->formatDisplay($bs->ingredient, $suggestedBase),
                    'reason' => (string) ($rec['reason'] ?? ''),
                ];
            }
        }

        return [
            'recommendations' => $enriched,
            'summary_note' => $summaryNote,
            'used_fallback' => $usedFallback,
        ];
    }

    /**
     * Feature C — Daily Profit & Variance AI Briefing:
     * Queries a rolling 7-day window + dedicated yesterday snapshot (compact SQL aggregates)
     * and caches in `ai_daily_briefings` per booth_id + recap_date.
     */
    public function getOrGenerateDailyBriefing(int $ownerId, ?Booth $booth = null, ?Carbon $date = null, bool $forceRefresh = false): AiDailyBriefing
    {
        $anchorDate = ($date ?? now())->copy();
        $targetDate = $anchorDate->toDateString();
        $yesterdayDate = $anchorDate->copy()->subDay()->toDateString();
        $windowStart = $anchorDate->copy()->subDays(6)->startOfDay();
        $windowStartDate = $windowStart->toDateString();
        $boothId = $booth?->id;

        if (! $forceRefresh) {
            $existing = AiDailyBriefing::where('booth_id', $boothId)
                ->whereDate('recap_date', $targetDate)
                ->first();

            if ($existing) {
                return $existing;
            }
        }

        $boothIds = $boothId
            ? [$boothId]
            : Booth::where('owner_id', $ownerId)->pluck('id')->all();

        // 1. Rolling 7-day daily_booth_recaps (compact daily aggregates)
        $recaps7d = empty($boothIds)
            ? collect()
            : DailyBoothRecap::whereIn('booth_id', $boothIds)
                ->whereBetween('recap_date', [$windowStartDate, $targetDate])
                ->orderBy('recap_date')
                ->get();

        $dailyTrend7d = $recaps7d
            ->groupBy(fn (DailyBoothRecap $r): string => $r->recap_date instanceof Carbon ? $r->recap_date->toDateString() : (string) $r->recap_date)
            ->map(function ($rows, string $dateStr): array {
                $d = Carbon::parse($dateStr);

                return [
                    'tanggal' => $dateStr,
                    'hari' => $d->translatedFormat('l'),
                    'libur' => $rows->every(fn (DailyBoothRecap $r): bool => (bool) $r->is_holiday),
                    'transaksi' => (int) $rows->sum('total_transactions'),
                    'omzet' => round((float) $rows->sum('total_revenue'), 2),
                    'biaya_booth' => round((float) $rows->sum('total_operational_expense'), 2),
                    'susut_opname' => round((float) $rows->sum('stock_variance_cost'), 2),
                    'laba_bersih' => round((float) $rows->sum('net_profit'), 2),
                ];
            })
            ->values()
            ->all();

        // 2. Dedicated Yesterday Snapshot
        $yesterdayRecaps = $recaps7d->filter(
            fn (DailyBoothRecap $r): bool => ($r->recap_date instanceof Carbon ? $r->recap_date->toDateString() : (string) $r->recap_date) === $yesterdayDate
        );

        $yesterdayTopMenus = empty($boothIds)
            ? []
            : TransactionItem::query()
                ->join('transactions', 'transactions.id', '=', 'transaction_items.transaction_id')
                ->whereIn('transactions.booth_id', $boothIds)
                ->whereDate('transactions.created_at', $yesterdayDate)
                ->where('transactions.payment_status', 'paid')
                ->groupBy('transaction_items.menu_name_snapshot')
                ->selectRaw('transaction_items.menu_name_snapshot AS menu_name, SUM(transaction_items.quantity) AS qty_sold, SUM(transaction_items.subtotal) AS revenue, SUM((transaction_items.final_unit_price - transaction_items.final_unit_hpp) * transaction_items.quantity) AS gross_margin')
                ->orderByDesc('qty_sold')
                ->limit(3)
                ->get()
                ->toArray();

        $yesterdaySnapshot = [
            'tanggal' => $yesterdayDate,
            'transaksi_lunas' => (int) $yesterdayRecaps->sum('total_transactions'),
            'omzet_bruto' => round((float) $yesterdayRecaps->sum('total_revenue'), 2),
            'total_hpp' => round((float) $yesterdayRecaps->sum('total_hpp_used'), 2),
            'total_biaya_booth' => round((float) $yesterdayRecaps->sum('total_operational_expense'), 2),
            'total_selisih_stok_fisik' => round((float) $yesterdayRecaps->sum('stock_variance_cost'), 2),
            'laba_bersih' => round((float) $yesterdayRecaps->sum('net_profit'), 2),
            'menu_terlaris_kemarin' => $yesterdayTopMenus,
        ];

        // 3. Top Stock Opname Variance (rolling 7 days, worst losses first)
        $topVariance = empty($boothIds)
            ? []
            : BoothStockOpname::with(['ingredient.baseUnit', 'booth'])
                ->whereIn('booth_id', $boothIds)
                ->whereBetween('opname_date', [$windowStartDate, $targetDate])
                ->where('variance_cost', '!=', 0)
                ->orderByDesc('variance_cost')
                ->limit(6)
                ->get()
                ->map(fn (BoothStockOpname $o): array => [
                    'tanggal' => $o->opname_date instanceof Carbon ? $o->opname_date->toDateString() : (string) $o->opname_date,
                    'booth' => $o->booth?->name,
                    'bahan' => $o->ingredient?->name,
                    'selisih_satuan_dasar' => (float) $o->variance_base,
                    'satuan_dasar' => $o->ingredient?->baseUnit?->symbol,
                    'dampak_biaya' => (float) $o->variance_cost,
                    'alasan' => $o->reason,
                ])->all();

        // 4. Top Menus & Modifiers (rolling 7 days)
        $topMenus7d = empty($boothIds)
            ? []
            : TransactionItem::query()
                ->join('transactions', 'transactions.id', '=', 'transaction_items.transaction_id')
                ->whereIn('transactions.booth_id', $boothIds)
                ->whereBetween('transactions.created_at', [$windowStart, $anchorDate->copy()->endOfDay()])
                ->where('transactions.payment_status', 'paid')
                ->groupBy('transaction_items.menu_name_snapshot')
                ->selectRaw('transaction_items.menu_name_snapshot AS menu_name, SUM(transaction_items.quantity) AS qty_sold, SUM(transaction_items.subtotal) AS revenue, SUM((transaction_items.final_unit_price - transaction_items.final_unit_hpp) * transaction_items.quantity) AS gross_margin')
                ->orderByDesc('gross_margin')
                ->limit(5)
                ->get()
                ->toArray();

        $modifierTrends7d = empty($boothIds)
            ? []
            : TransactionItemModifier::query()
                ->join('transaction_items', 'transaction_items.id', '=', 'transaction_item_modifiers.transaction_item_id')
                ->join('transactions', 'transactions.id', '=', 'transaction_items.transaction_id')
                ->join('ingredients', 'ingredients.id', '=', 'transaction_item_modifiers.ingredient_id')
                ->whereIn('transactions.booth_id', $boothIds)
                ->whereBetween('transactions.created_at', [$windowStart, $anchorDate->copy()->endOfDay()])
                ->whereIn('transactions.payment_status', ['paid', 'hold_unpaid'])
                ->groupBy('ingredients.name', 'transaction_item_modifiers.modifier_type')
                ->selectRaw('ingredients.name AS ingredient_name, transaction_item_modifiers.modifier_type, COUNT(*) AS usage_count, SUM(transaction_item_modifiers.price_delta * transaction_items.quantity) AS extra_revenue')
                ->orderByDesc('usage_count')
                ->limit(6)
                ->get()
                ->toArray();

        // 5. Critical Warehouse & Booth Stocks
        $lowWarehouse = Ingredient::where('owner_id', $ownerId)
            ->whereColumn('warehouse_stock_base', '<=', 'min_warehouse_alert')
            ->with('displayUnit')
            ->limit(6)
            ->get()
            ->map(fn (Ingredient $i): array => [
                'name' => $i->name,
                'stock' => $this->unitConversion->formatDisplay($i, (float) $i->warehouse_stock_base),
                'min_alert' => $this->unitConversion->formatDisplay($i, (float) $i->min_warehouse_alert),
            ])->all();

        $lowBoothStocks = empty($boothIds)
            ? []
            : BoothStock::with(['booth', 'ingredient.displayUnit'])
                ->whereIn('booth_id', $boothIds)
                ->whereColumn('current_stock_base', '<', 'target_par_level_base')
                ->limit(8)
                ->get()
                ->map(fn (BoothStock $bs): array => [
                    'booth' => $bs->booth->name,
                    'ingredient' => $bs->ingredient->name,
                    'current' => $this->unitConversion->formatDisplay($bs->ingredient, (float) $bs->current_stock_base),
                    'par' => $this->unitConversion->formatDisplay($bs->ingredient, (float) $bs->target_par_level_base),
                ])->all();

        // 6. Aggregated Booth Expenses (rolling 7 days by category)
        $expensesSummary7d = empty($boothIds)
            ? []
            : BoothExpense::query()
                ->whereIn('booth_id', $boothIds)
                ->whereBetween('expense_date', [$windowStartDate, $targetDate])
                ->groupBy('category')
                ->selectRaw('category, COUNT(*) AS jumlah_nota, SUM(amount) AS total_biaya')
                ->orderByDesc('total_biaya')
                ->get()
                ->toArray();

        $factsPayload = [
            'tanggal_laporan' => $targetDate,
            'cakupan' => $booth ? "Booth {$booth->name} ({$booth->code})" : 'Konsolidasi Semua Booth',
            'ringkasan_7_hari_terakhir' => [
                'periode' => "{$windowStartDate} s/d {$targetDate}",
                'total_transaksi' => (int) $recaps7d->sum('total_transactions'),
                'total_omzet' => round((float) $recaps7d->sum('total_revenue'), 2),
                'total_hpp' => round((float) $recaps7d->sum('total_hpp_used'), 2),
                'total_biaya_booth' => round((float) $recaps7d->sum('total_operational_expense'), 2),
                'total_susut_opname' => round((float) $recaps7d->sum('stock_variance_cost'), 2),
                'total_laba_bersih' => round((float) $recaps7d->sum('net_profit'), 2),
                'tren_harian' => $dailyTrend7d,
            ],
            'ringkasan_kemarin' => $yesterdaySnapshot,
            'selisih_stok_opname_teratas' => $topVariance,
            'top_menu_margin_7_hari' => $topMenus7d,
            'tren_modifier_7_hari' => $modifierTrends7d,
            'biaya_booth_per_kategori_7_hari' => $expensesSummary7d,
            'peringatan_stok_gudang' => $lowWarehouse,
            'peringatan_stok_booth' => $lowBoothStocks,
        ];

        $markdown = '';
        $modelUsed = config('ai.providers.gemini.models.text.default', 'gemini-3-flash-preview');

        try {
            if (filled(config('ai.providers.gemini.key'))) {
                $response = (new DailyBriefingAgent)->prompt(
                    "Susun Briefing Operasional & Profit Harian berdasarkan data faktual berikut:\n\n"
                    .json_encode($factsPayload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
                    provider: \Laravel\Ai\Enums\Lab::Gemini,
                    model: $modelUsed
                );
                $markdown = trim((string) $response->text);
            }
        } catch (Throwable $e) {
            Log::warning('Gemini DailyBriefingAgent failed, using deterministic summary.', ['error' => $e->getMessage()]);
        }

        if ($markdown === '') {
            $modelUsed = 'deterministic-fallback';
            $markdown = $this->buildFallbackBriefingMarkdown($factsPayload);
        }

        $restockJson = [
            'low_warehouse' => $lowWarehouse,
            'low_booth' => $lowBoothStocks,
        ];

        $existing = AiDailyBriefing::where('booth_id', $boothId)
            ->whereDate('recap_date', $targetDate)
            ->first();

        if ($existing) {
            $existing->update([
                'summary_markdown' => $markdown,
                'restock_recommendations_json' => $restockJson,
                'model_used' => $modelUsed,
            ]);

            return $existing->fresh();
        }

        return AiDailyBriefing::create([
            'booth_id' => $boothId,
            'recap_date' => $targetDate,
            'summary_markdown' => $markdown,
            'restock_recommendations_json' => $restockJson,
            'model_used' => $modelUsed,
        ]);
    }

    protected function buildFallbackBriefingMarkdown(array $facts): string
    {
        $r7 = $facts['ringkasan_7_hari_terakhir'];
        $yk = $facts['ringkasan_kemarin'];
        $fmt = fn (float $v): string => 'Rp '.number_format($v, 0, ',', '.');

        $lines = [
            '### 1. Ringkasan Keseluruhan (7 Hari Terakhir)',
            "- **Periode ({$facts['cakupan']}):** {$r7['periode']}",
            "- **Total Transaksi:** {$r7['total_transaksi']} nota",
            "- **Total Omzet:** **{$fmt((float) $r7['total_omzet'])}** · **Laba Bersih:** **{$fmt((float) $r7['total_laba_bersih'])}**",
            "- **Biaya Booth:** {$fmt((float) $r7['total_biaya_booth'])} · **Susut Opname:** {$fmt((float) $r7['total_susut_opname'])}",
            '',
            "### 2. Ringkasan Khusus Hari Kemarin ({$yk['tanggal']})",
            "- **Transaksi Lunas:** {$yk['transaksi_lunas']} nota",
            "- **Omzet:** **{$fmt((float) $yk['omzet_bruto'])}** · **HPP:** {$fmt((float) $yk['total_hpp'])}",
            "- **Biaya Ops:** {$fmt((float) $yk['total_biaya_booth'])} · **Susut Opname:** {$fmt((float) $yk['total_selisih_stok_fisik'])}",
            "- **Laba Bersih Kemarin:** **{$fmt((float) $yk['laba_bersih'])}**",
        ];

        if (! empty($yk['menu_terlaris_kemarin'])) {
            $topNames = collect($yk['menu_terlaris_kemarin'])
                ->map(fn (array $m): string => "{$m['menu_name']} ({$m['qty_sold']}x)")
                ->implode(', ');
            $lines[] = "- **Menu Terlaris Kemarin:** {$topNames}";
        }

        $lines[] = '';
        $lines[] = '### 3. Yang Harus Diperbaiki Hari Ini';

        if (! empty($facts['selisih_stok_opname_teratas'])) {
            foreach (array_slice($facts['selisih_stok_opname_teratas'], 0, 3) as $v) {
                $lines[] = "- **[{$v['booth']}] {$v['bahan']}:** susut **{$fmt((float) $v['dampak_biaya'])}**".($v['alasan'] ? " ({$v['alasan']})" : '');
            }
        } else {
            $lines[] = '- Tidak ada selisih stok opname signifikan dalam 7 hari terakhir.';
        }

        foreach (array_slice($facts['peringatan_stok_gudang'], 0, 3) as $w) {
            $lines[] = "- **[Gudang] {$w['name']}:** tersisa {$w['stock']} (batas min {$w['min_alert']}).";
        }
        foreach (array_slice($facts['peringatan_stok_booth'], 0, 3) as $b) {
            $lines[] = "- **[{$b['booth']}] {$b['ingredient']}:** sisa {$b['current']} (par {$b['par']}).";
        }

        $lines[] = '';
        $lines[] = '### 4. Saran & Rencana Aksi Hari Ini';
        $lines[] = '- Prioritaskan **Auto-Restock** pada bahan booth yang berada di bawah target par level.';
        $lines[] = '- Lakukan pengecekan takaran resep untuk bahan dengan selisih stok opname tertinggi.';
        $lines[] = '- Dorong penjualan menu margin tinggi saat jam ramai.';

        return implode("\n", $lines);
    }
}
