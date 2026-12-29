<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\AiDailyBriefing;
use App\Models\Booth;
use App\Models\BoothStock;
use App\Models\Ingredient;
use App\Models\Transaction;
use App\Services\GeminiAiService;
use App\Services\RecapService;
use App\Services\ReportService;
use App\Services\ShiftSchedulerService;
use App\Services\UnitConversionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        protected RecapService $recapService,
        protected ReportService $reportService,
        protected GeminiAiService $geminiAi,
        protected UnitConversionService $unitConversion,
        protected ShiftSchedulerService $shiftScheduler
    ) {}

    public function index(Request $request): View
    {
        $owner = $request->user();
        $booths = Booth::where('owner_id', $owner->id)->orderBy('code')->get();

        $selectedBoothId = $request->query('booth_id') ? (int) $request->query('booth_id') : null;
        $selectedBooth = $selectedBoothId
            ? $booths->firstWhere('id', $selectedBoothId)
            : null;

        if ($selectedBoothId && ! $selectedBooth) {
            $selectedBoothId = null;
        }

        $isoYearWeek = $request->query('week') ? (int) $request->query('week') : (int) now()->format('oW');
        $weeklyRecap = $this->recapService->getWeeklyRecap($owner->id, $selectedBoothId, $isoYearWeek);

        // Grafik tren (Senin–Minggu ISO atau 7/14/30 hari terakhir)
        $range = $this->reportService->resolveRange(
            $request->query('range') ? (string) $request->query('range') : null,
            $isoYearWeek
        );
        $rangeMode = $range['mode'];
        $rangeLabel = $range['label'];
        $trend = $this->reportService->trend($owner->id, $selectedBoothId, $range['from'], $range['to']);
        $exportQuery = array_filter([
            'booth_id' => $selectedBoothId,
            'week' => $rangeMode === 'week' ? $isoYearWeek : null,
            'range' => $rangeMode === 'week' ? null : $rangeMode,
        ]);

        // Low warehouse stock alerts
        $lowWarehouseItems = Ingredient::where('owner_id', $owner->id)
            ->whereColumn('warehouse_stock_base', '<=', 'min_warehouse_alert')
            ->with(['displayUnit', 'baseUnit'])
            ->orderBy('warehouse_stock_base')
            ->get()
            ->map(function (Ingredient $ing): array {
                return [
                    'id' => $ing->id,
                    'sku' => $ing->sku,
                    'name' => $ing->name,
                    'stock_display' => $this->unitConversion->formatDisplay($ing, (float) $ing->warehouse_stock_base),
                    'alert_display' => $this->unitConversion->formatDisplay($ing, (float) $ing->min_warehouse_alert),
                ];
            });

        // Booth par alerts
        $boothIds = $selectedBooth ? [$selectedBooth->id] : $booths->pluck('id')->all();
        $lowBoothStocks = empty($boothIds)
            ? collect()
            : BoothStock::with(['booth', 'ingredient.displayUnit'])
                ->whereIn('booth_id', $boothIds)
                ->whereColumn('current_stock_base', '<', 'target_par_level_base')
                ->get()
                ->map(function (BoothStock $bs): array {
                    return [
                        'id' => $bs->id,
                        'booth_id' => $bs->booth_id,
                        'booth_name' => $bs->booth->name,
                        'ingredient_name' => $bs->ingredient->name,
                        'current_display' => $this->unitConversion->formatDisplay($bs->ingredient, (float) $bs->current_stock_base),
                        'par_display' => $this->unitConversion->formatDisplay($bs->ingredient, (float) $bs->target_par_level_base),
                        'ai_suggested_display' => $bs->ai_suggested_par_base !== null
                            ? $this->unitConversion->formatDisplay($bs->ingredient, (float) $bs->ai_suggested_par_base)
                            : null,
                    ];
                });

        // Today KPIs
        $todayStr = now()->toDateString();
        $todayStats = empty($boothIds)
            ? ['revenue' => 0, 'transactions' => 0, 'hold_count' => 0]
            : [
                'revenue' => (float) Transaction::whereIn('booth_id', $boothIds)
                    ->whereDate('created_at', $todayStr)
                    ->where('payment_status', 'paid')
                    ->sum('grand_total'),
                'transactions' => Transaction::whereIn('booth_id', $boothIds)
                    ->whereDate('created_at', $todayStr)
                    ->where('payment_status', 'paid')
                    ->count(),
                'hold_count' => Transaction::whereIn('booth_id', $boothIds)
                    ->where('payment_status', 'hold_unpaid')
                    ->count(),
            ];

        // Cached AI daily briefing for today
        $briefing = AiDailyBriefing::where('booth_id', $selectedBoothId)
            ->whereDate('recap_date', $todayStr)
            ->first();

        $briefingHtml = $briefing ? Str::markdown($briefing->summary_markdown) : null;

        // Booth stocks with AI recommendations if any
        $aiSuggestedStocks = empty($boothIds)
            ? collect()
            : BoothStock::with(['booth', 'ingredient.displayUnit'])
                ->whereIn('booth_id', $boothIds)
                ->whereNotNull('ai_suggested_par_base')
                ->get()
                ->map(fn (BoothStock $bs): array => [
                    'id' => $bs->id,
                    'booth_id' => $bs->booth_id,
                    'booth_name' => $bs->booth->name,
                    'ingredient_name' => $bs->ingredient->name,
                    'current_par_display' => $this->unitConversion->formatDisplay($bs->ingredient, (float) $bs->target_par_level_base),
                    'ai_suggested_display' => $this->unitConversion->formatDisplay($bs->ingredient, (float) $bs->ai_suggested_par_base),
                    'differs' => abs((float) $bs->ai_suggested_par_base - (float) $bs->target_par_level_base) > 0.01,
                ]);

        // Previous & Next ISO weeks for navigation
        $isoYear = (int) substr((string) $isoYearWeek, 0, 4);
        $isoWeek = (int) substr((string) $isoYearWeek, 4, 2);
        $currentMonday = now()->setISODate($isoYear, $isoWeek, 1);
        $prevWeek = (int) $currentMonday->copy()->subWeek()->format('oW');
        $nextWeek = (int) $currentMonday->copy()->addWeek()->format('oW');

        $scheduleStrip = $this->shiftScheduler->getDateStripSummary($owner->id, $selectedBoothId);

        return view('owner.dashboard', compact(
            'booths',
            'selectedBooth',
            'selectedBoothId',
            'weeklyRecap',
            'prevWeek',
            'nextWeek',
            'lowWarehouseItems',
            'lowBoothStocks',
            'todayStats',
            'briefing',
            'briefingHtml',
            'aiSuggestedStocks',
            'trend',
            'rangeMode',
            'rangeLabel',
            'exportQuery',
            'scheduleStrip'
        ));
    }

    public function generateBriefing(Request $request): JsonResponse
    {
        $owner = $request->user();
        $boothId = $request->input('booth_id') ? (int) $request->input('booth_id') : null;
        $booth = null;

        if ($boothId) {
            $booth = Booth::where('owner_id', $owner->id)->findOrFail($boothId);
        }

        $briefing = $this->geminiAi->getOrGenerateDailyBriefing($owner->id, $booth, now(), forceRefresh: true);

        return response()->json([
            'id' => $briefing->id,
            'model_used' => $briefing->model_used,
            'updated_at' => $briefing->updated_at->format('H:i'),
            'html' => Str::markdown($briefing->summary_markdown),
        ]);
    }

    public function recommendParLevels(Request $request, Booth $booth): JsonResponse
    {
        abort_unless((int) $booth->owner_id === (int) $request->user()->id, 403);

        $result = $this->geminiAi->recommendParLevels($booth);

        return response()->json($result);
    }

    public function applyParLevel(Request $request, BoothStock $boothStock): RedirectResponse|JsonResponse
    {
        $boothStock->load('booth');
        abort_unless((int) $boothStock->booth->owner_id === (int) $request->user()->id, 403);

        if ($boothStock->ai_suggested_par_base !== null) {
            $boothStock->update([
                'target_par_level_base' => $boothStock->ai_suggested_par_base,
            ]);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Target par level berhasil diterapkan.']);
        }

        return back()->with('success', 'Target par level rekomendasi AI berhasil diterapkan.');
    }

    public function applyAllParLevels(Request $request, Booth $booth): RedirectResponse|JsonResponse
    {
        abort_unless((int) $booth->owner_id === (int) $request->user()->id, 403);

        $updated = 0;
        $stocks = BoothStock::where('booth_id', $booth->id)
            ->whereNotNull('ai_suggested_par_base')
            ->get();

        foreach ($stocks as $bs) {
            $bs->update(['target_par_level_base' => $bs->ai_suggested_par_base]);
            $updated++;
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => "{$updated} target par level berhasil diperbarui."]);
        }

        return back()->with('success', "{$updated} target par level rekomendasi AI pada {$booth->name} berhasil diterapkan.");
    }
}
