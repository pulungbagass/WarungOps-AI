<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Booth;
use App\Models\BoothStock;
use App\Services\UnitConversionService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ParLevelController extends Controller
{
    public function __construct(
        protected UnitConversionService $unitConversion
    ) {}

    public function index(Request $request): View
    {
        $owner = $request->user();
        $booths = Booth::where('owner_id', $owner->id)->orderBy('code')->get();

        $selectedBoothId = $request->query('booth_id') ? (int) $request->query('booth_id') : null;
        $selectedBooth = $selectedBoothId ? $booths->firstWhere('id', $selectedBoothId) : null;
        if ($selectedBoothId && ! $selectedBooth) {
            $selectedBoothId = null;
        }

        $boothIds = $selectedBooth ? [$selectedBooth->id] : $booths->pluck('id')->all();

        $stocks = empty($boothIds)
            ? collect()
            : BoothStock::with(['booth', 'ingredient.displayUnit', 'ingredient.baseUnit'])
                ->whereIn('booth_id', $boothIds)
                ->orderBy('booth_id')
                ->get()
                ->map(function (BoothStock $bs): array {
                    $currentBase = (float) $bs->current_stock_base;
                    $parBase = (float) $bs->target_par_level_base;
                    $suggestedBase = $bs->ai_suggested_par_base !== null ? (float) $bs->ai_suggested_par_base : null;
                    $diffBase = $suggestedBase !== null ? ($suggestedBase - $parBase) : null;

                    $diffDisplay = null;
                    if ($diffBase !== null) {
                        $sign = $diffBase > 0.0001 ? '+' : ($diffBase < -0.0001 ? '−' : '');
                        $diffDisplay = abs($diffBase) <= 0.0001
                            ? '0'
                            : $sign.$this->unitConversion->formatDisplay($bs->ingredient, abs($diffBase));
                    }

                    return [
                        'id' => $bs->id,
                        'booth_id' => $bs->booth_id,
                        'booth_code' => $bs->booth->code,
                        'booth_name' => $bs->booth->name,
                        'ingredient_id' => $bs->ingredient_id,
                        'ingredient_name' => $bs->ingredient->name,
                        'sku' => $bs->ingredient->sku,
                        'current_display' => $this->unitConversion->formatDisplay($bs->ingredient, $currentBase),
                        'par_display' => $this->unitConversion->formatDisplay($bs->ingredient, $parBase),
                        'ai_suggested_display' => $suggestedBase !== null
                            ? $this->unitConversion->formatDisplay($bs->ingredient, $suggestedBase)
                            : null,
                        'diff_display' => $diffDisplay,
                        'diff_positive' => $diffBase !== null && $diffBase > 0.0001,
                        'diff_negative' => $diffBase !== null && $diffBase < -0.0001,
                        'is_below_par' => $currentBase < $parBase,
                        'has_ai_suggestion' => $suggestedBase !== null,
                    ];
                })
                ->sortBy('ingredient_name')
                ->values();

        $stats = [
            'total_items' => $stocks->count(),
            'ai_suggested_count' => $stocks->where('has_ai_suggestion', true)->count(),
            'below_par_count' => $stocks->where('is_below_par', true)->count(),
        ];

        $analyzeBoothId = $selectedBoothId ?? $booths->first()?->id;

        return view('owner.par-levels', compact(
            'booths',
            'selectedBooth',
            'selectedBoothId',
            'analyzeBoothId',
            'stocks',
            'stats'
        ));
    }
}
