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
     * Generates and caches in `ai_daily_briefings` an executive Bahasa Indonesia summary.
     */
    public function getOrGenerateDailyBriefing(int $ownerId, ?Booth $booth = null, ?Carbon $date = null, bool $forceRefresh = false): AiDailyBriefing
    {
        $targetDate = ($date ?? now())->toDateString();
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

        $recaps = empty($boothIds)
            ? collect()
            : DailyBoothRecap::with('booth')
                ->whereIn('booth_id', $boothIds)
                ->whereDate('recap_date', $targetDate)
                ->get();

        $totalRevenue = round((float) $recaps->sum('total_revenue'), 2);
        $totalHpp = round((float) $recaps->sum('total_hpp_used'), 2);
        $totalExpense = round((float) $recaps->sum('total_operational_expense'), 2);
        $totalVariance = round((float) $recaps->sum('stock_variance_cost'), 2);
        $netProfit = round((float) $recaps->sum('net_profit'), 2);
        $totalTrx = (int) $recaps->sum('total_transactions');

        // Selisih stok fisik (stok opname) hari ini — urut dari kerugian terbesar
        $topVariance = empty($boothIds)
            ? []
            : BoothStockOpname::with(['ingredient.baseUnit', 'booth'])
                ->whereIn('booth_id', $boothIds)
                ->whereDate('opname_date', $targetDate)
                ->where('variance_cost', '!=', 0)
                ->orderByDesc('variance_cost')
                ->limit(6)
                ->get()
                ->map(fn (BoothStockOpname $o): array => [
                    'booth' => $o->booth?->name,
                    'bahan' => $o->ingredient?->name,
                    'selisih_satuan_dasar' => (float) $o->variance_base,
                    'satuan_dasar' => $o->ingredient?->baseUnit?->symbol,
                    'dampak_biaya' => (float) $o->variance_cost,
                    'alasan' => $o->reason,
                ])->all();

        $topMenus = empty($boothIds)
            ? collect()
            : TransactionItem::query()
                ->join('transactions', 'transactions.id', '=', 'transaction_items.transaction_id')
                ->whereIn('transactions.booth_id', $boothIds)
                ->whereDate('transactions.created_at', $targetDate)
                ->where('transactions.payment_status', 'paid')
                ->groupBy('transaction_items.menu_name_snapshot')
                ->selectRaw('transaction_items.menu_name_snapshot AS menu_name, SUM(transaction_items.quantity) AS qty_sold, SUM(transaction_items.subtotal) AS revenue, SUM((transaction_items.final_unit_price - transaction_items.final_unit_hpp) * transaction_items.quantity) AS gross_margin')
                ->orderByDesc('gross_margin')
                ->limit(5)
                ->get()
                ->toArray();

        $modifierTrends = empty($boothIds)
            ? collect()
            : TransactionItemModifier::query()
                ->join('transaction_items', 'transaction_items.id', '=', 'transaction_item_modifiers.transaction_item_id')
                ->join('transactions', 'transactions.id', '=', 'transaction_items.transaction_id')
                ->join('ingredients', 'ingredients.id', '=', 'transaction_item_modifiers.ingredient_id')
                ->whereIn('transactions.booth_id', $boothIds)
                ->whereDate('transactions.created_at', $targetDate)
                ->whereIn('transactions.payment_status', ['paid', 'hold_unpaid'])
                ->groupBy('ingredients.name', 'transaction_item_modifiers.modifier_type')
                ->selectRaw('ingredients.name AS ingredient_name, transaction_item_modifiers.modifier_type, COUNT(*) AS usage_count, SUM(transaction_item_modifiers.price_delta * transaction_items.quantity) AS extra_revenue')
                ->orderByDesc('usage_count')
                ->limit(6)
                ->get()
                ->toArray();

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

        $expensesDetail = empty($boothIds)
            ? []
            : BoothExpense::with('booth')
                ->whereIn('booth_id', $boothIds)
                ->whereDate('expense_date', $targetDate)
                ->get(['booth_id', 'category', 'title', 'amount'])
                ->toArray();

        $factsPayload = [
            'tanggal' => $targetDate,
            'cakupan' => $booth ? "Booth {$booth->name} ({$booth->code})" : 'Konsolidasi Semua Booth',
            'ringkasan_keuangan' => [
                'total_transaksi' => $totalTrx,
                'omzet_bruto' => $totalRevenue,
                'total_hpp' => $totalHpp,
                'total_biaya_booth' => $totalExpense,
                'total_selisih_stok_fisik' => $totalVariance,
                'laba_bersih' => $netProfit,
            ],
            'selisih_stok_opname_teratas' => $topVariance,
            'top_menu_margin' => $topMenus,
            'tren_modifier_addon_lesson' => $modifierTrends,
            'biaya_booth_hari_ini' => $expensesDetail,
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
        $fin = $facts['ringkasan_keuangan'];
        $fmt = fn (float $v): string => 'Rp '.number_format($v, 0, ',', '.');

        $lines = [
            "### Ringkasan Operasional ({$facts['cakupan']}) — {$facts['tanggal']}",
            "- **Transaksi Lunas:** {$fin['total_transaksi']} nota",
            "- **Omzet Bruto:** {$fmt((float) $fin['omzet_bruto'])}",
            "- **Total HPP:** {$fmt((float) $fin['total_hpp'])}",
            "- **Biaya Operasional Booth:** {$fmt((float) $fin['total_biaya_booth'])}",
            "- **Selisih Stok Fisik (Susut):** {$fmt((float) ($fin['total_selisih_stok_fisik'] ?? 0))}",
            "- **Laba Bersih:** **{$fmt((float) $fin['laba_bersih'])}**",
            '',
        ];

        if (! empty($facts['top_menu_margin'])) {
            $lines[] = '**Menu Margin Terbaik:**';
            foreach ($facts['top_menu_margin'] as $m) {
                $lines[] = "- {$m['menu_name']} ({$m['qty_sold']}x terjual, margin ".$fmt((float) $m['gross_margin']).')';
            }
            $lines[] = '';
        }

        if (! empty($facts['selisih_stok_opname_teratas'])) {
            $lines[] = '**Selisih Stok Opname Terbesar:**';
            foreach ($facts['selisih_stok_opname_teratas'] as $v) {
                $lines[] = "- [{$v['booth']}] {$v['bahan']}: dampak ".$fmt((float) $v['dampak_biaya']).($v['alasan'] ? " ({$v['alasan']})" : '');
            }
            $lines[] = '';
        }

        if (! empty($facts['peringatan_stok_booth']) || ! empty($facts['peringatan_stok_gudang'])) {
            $lines[] = '**Peringatan Restock:**';
            foreach ($facts['peringatan_stok_gudang'] as $w) {
                $lines[] = "- [Gudang] {$w['name']} tersisa {$w['stock']} (batas minimum {$w['min_alert']})";
            }
            foreach (array_slice($facts['peringatan_stok_booth'], 0, 5) as $b) {
                $lines[] = "- [{$b['booth']}] {$b['ingredient']} sisa {$b['current']} (par {$b['par']}) — klik Auto-Restock.";
            }
        }

        return implode("\n", $lines);
    }
}
