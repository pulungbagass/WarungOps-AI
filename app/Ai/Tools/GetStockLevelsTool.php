<?php

namespace App\Ai\Tools;

use App\Ai\Tools\Concerns\ResolvesCopilotScope;
use App\Models\BoothStock;
use App\Models\Ingredient;
use App\Services\UnitConversionService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetStockLevelsTool implements Tool
{
    use ResolvesCopilotScope;

    public function description(): Stringable|string
    {
        return 'Mengecek stok Gudang Utama dan stok tiap booth (dalam satuan tampilan), peringatan stok rendah, serta target par level.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'ingredient_name' => $schema->string()->description('Filter nama bahan, mis. "ayam" (opsional).'),
            'only_low' => $schema->boolean()->description('true = hanya tampilkan stok kritis/di bawah par (default true).'),
            'booth_id' => $schema->integer()->description('ID booth (opsional).'),
            'booth_name' => $schema->string()->description('Nama atau kode booth (opsional).'),
        ];
    }

    public function handle(Request $request): Stringable|string
    {
        $conv = app(UnitConversionService::class);
        $onlyLowArg = $this->arg($request, 'only_low');
        $onlyLow = $onlyLowArg === null ? true : filter_var($onlyLowArg, FILTER_VALIDATE_BOOLEAN);
        $name = $this->arg($request, 'ingredient_name');

        $booths = $this->resolveBooths(
            $this->arg($request, 'booth_id') ? (int) $this->arg($request, 'booth_id') : null,
            $this->arg($request, 'booth_name')
        );
        if ($booths['error']) {
            return $this->json(['error' => $booths['error']]);
        }

        $like = filled($name) ? '%'.str_replace(['%', '_'], ['\\%', '\\_'], trim((string) $name)).'%' : null;

        $warehouse = Ingredient::with(['baseUnit', 'displayUnit'])
            ->where('owner_id', $this->ownerId)
            ->when($like, fn ($q) => $q->where('name', 'like', $like))
            ->orderBy('name')
            ->get()
            ->map(fn (Ingredient $i): array => [
                'bahan' => $i->name,
                'stok_gudang' => $conv->formatDisplay($i, (float) $i->warehouse_stock_base),
                'batas_minimum' => $conv->formatDisplay($i, (float) $i->min_warehouse_alert),
                'kritis' => (float) $i->warehouse_stock_base <= (float) $i->min_warehouse_alert,
            ])
            ->when($onlyLow, fn ($c) => $c->where('kritis', true))
            ->take(25)->values()->all();

        $boothStocks = empty($booths['ids']) ? [] : BoothStock::with(['booth', 'ingredient.baseUnit', 'ingredient.displayUnit'])
            ->whereIn('booth_id', $booths['ids'])
            ->whereHas('ingredient', fn ($q) => $q->where('owner_id', $this->ownerId)
                ->when($like, fn ($qq) => $qq->where('name', 'like', $like)))
            ->get()
            ->map(fn (BoothStock $b): array => [
                'booth' => $b->booth?->name,
                'bahan' => $b->ingredient->name,
                'stok_booth' => $conv->formatDisplay($b->ingredient, (float) $b->current_stock_base),
                'target_par' => $conv->formatDisplay($b->ingredient, (float) $b->target_par_level_base),
                'di_bawah_par' => (float) $b->current_stock_base < (float) $b->target_par_level_base,
            ])
            ->when($onlyLow, fn ($c) => $c->where('di_bawah_par', true))
            ->take(40)->values()->all();

        return $this->json([
            'cakupan_booth' => $booths['label'],
            'hanya_stok_rendah' => $onlyLow,
            'gudang_utama' => $warehouse,
            'stok_booth' => $boothStocks,
        ]);
    }
}
