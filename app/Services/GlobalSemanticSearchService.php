<?php

namespace App\Services;

use App\Models\Booth;
use App\Models\BoothReadyMenu;
use App\Models\BoothStock;
use App\Models\Concerns\HasVectorEmbedding;
use App\Models\Ingredient;
use App\Models\Menu;
use App\Models\OperationalNote;
use Illuminate\Support\Facades\DB;

class GlobalSemanticSearchService
{
    public function __construct(
        protected EmbeddingService $embeddingService,
        protected UnitConversionService $unitConversion
    ) {}

    /**
     * Unified Command-Palette Semantic Search across Menus, Ingredients, and Operational Notes
     * combining MariaDB Native VECTOR(768) VEC_DISTANCE_COSINE + FULLTEXT + keyword boosting.
     *
     * @return array{query: string, menus: array<int, array<string, mixed>>, ingredients: array<int, array<string, mixed>>, notes: array<int, array<string, mixed>>}
     */
    public function search(string $query, int $ownerId, ?int $boothId = null, int $limit = 6): array
    {
        $trimmed = trim($query);
        if ($trimmed === '') {
            return [
                'query' => '',
                'menus' => [],
                'ingredients' => [],
                'notes' => [],
            ];
        }

        if (DB::connection()->getDriverName() !== 'mariadb') {
            return $this->keywordSearch($trimmed, $ownerId, $boothId, $limit);
        }

        $queryVector = $this->embeddingService->embedText($trimmed);
        $vecText = HasVectorEmbedding::vectorToText($queryVector);
        $likePattern = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $trimmed).'%';
        $ftTerms = $this->buildFulltextQuery($trimmed);

        // 1. Search Menus
        $menuRows = Menu::query()
            ->with(['category', 'recipes.ingredient'])
            ->where('menus.owner_id', $ownerId)
            ->where('menus.is_active', true)
            ->select('menus.*')
            ->selectRaw('COALESCE(VEC_DISTANCE_COSINE(menus.embedding, VEC_FromText(?)), 1.0) AS vec_dist', [$vecText])
            ->selectRaw(
                ($ftTerms !== ''
                    ? 'MATCH(menus.name, menus.description) AGAINST(? IN BOOLEAN MODE)'
                    : '0').' AS ft_score',
                $ftTerms !== '' ? [$ftTerms] : []
            )
            ->selectRaw('CASE WHEN menus.name LIKE ? OR menus.sku LIKE ? OR menus.description LIKE ? THEN 1 ELSE 0 END AS kw_hit', [$likePattern, $likePattern, $likePattern])
            ->orderByRaw('(kw_hit * 1.5 + ft_score * 0.6 - COALESCE(VEC_DISTANCE_COSINE(menus.embedding, VEC_FromText(?)), 1.0)) DESC', [$vecText])
            ->limit($limit)
            ->get();

        $readyMap = $boothId
            ? BoothReadyMenu::where('booth_id', $boothId)->pluck('ready_portions', 'menu_id')
            : collect();

        $menus = $menuRows->map(function (Menu $menu) use ($readyMap, $boothId): array {
            $margin = (float) $menu->selling_price - (float) $menu->calculated_hpp;

            return [
                'id' => $menu->id,
                'sku' => $menu->sku,
                'name' => $menu->name,
                'category' => $menu->category?->name ?? 'Umum',
                'fulfillment_type' => $menu->fulfillment_type,
                'selling_price' => (float) $menu->selling_price,
                'calculated_hpp' => (float) $menu->calculated_hpp,
                'margin' => $margin,
                'ready_portions' => $boothId && $menu->fulfillment_type === 'ready_batch'
                    ? (int) ($readyMap->get($menu->id, 0))
                    : null,
                'description' => $menu->description,
                'kw_hit' => (int) ($menu->kw_hit ?? 0),
                'vec_dist' => round((float) ($menu->vec_dist ?? 1.0), 4),
            ];
        })->values()->all();

        // 2. Search Ingredients
        $ingredientRows = Ingredient::query()
            ->with(['baseUnit', 'displayUnit'])
            ->where('ingredients.owner_id', $ownerId)
            ->select('ingredients.*')
            ->selectRaw('COALESCE(VEC_DISTANCE_COSINE(ingredients.embedding, VEC_FromText(?)), 1.0) AS vec_dist', [$vecText])
            ->selectRaw(
                ($ftTerms !== ''
                    ? 'MATCH(ingredients.name, ingredients.description) AGAINST(? IN BOOLEAN MODE)'
                    : '0').' AS ft_score',
                $ftTerms !== '' ? [$ftTerms] : []
            )
            ->selectRaw('CASE WHEN ingredients.name LIKE ? OR ingredients.sku LIKE ? OR ingredients.description LIKE ? THEN 1 ELSE 0 END AS kw_hit', [$likePattern, $likePattern, $likePattern])
            ->orderByRaw('(kw_hit * 1.5 + ft_score * 0.6 - COALESCE(VEC_DISTANCE_COSINE(ingredients.embedding, VEC_FromText(?)), 1.0)) DESC', [$vecText])
            ->limit($limit)
            ->get();

        $boothStockMap = $boothId
            ? BoothStock::where('booth_id', $boothId)->pluck('current_stock_base', 'ingredient_id')
            : collect();

        $ingredients = $ingredientRows->map(function (Ingredient $ing) use ($boothStockMap, $boothId): array {
            $whBase = (float) $ing->warehouse_stock_base;
            $boothBase = $boothId ? (float) ($boothStockMap->get($ing->id, 0.0)) : null;

            return [
                'id' => $ing->id,
                'sku' => $ing->sku,
                'name' => $ing->name,
                'item_type' => $ing->item_type,
                'warehouse_stock_display' => $this->unitConversion->formatDisplay($ing, $whBase),
                'is_low_warehouse' => $whBase <= (float) $ing->min_warehouse_alert,
                'booth_stock_display' => $boothBase !== null ? $this->unitConversion->formatDisplay($ing, $boothBase) : null,
                'avg_cost_per_base_unit' => (float) $ing->avg_cost_per_base_unit,
                'base_unit_symbol' => $ing->baseUnit?->symbol ?? '',
                'kw_hit' => (int) ($ing->kw_hit ?? 0),
                'vec_dist' => round((float) ($ing->vec_dist ?? 1.0), 4),
            ];
        })->values()->all();

        // 3. Search Operational Notes
        $noteRows = OperationalNote::query()
            ->with('booth')
            ->where('operational_notes.owner_id', $ownerId)
            ->when($boothId, function ($q) use ($boothId): void {
                $q->where(function ($sub) use ($boothId): void {
                    $sub->whereNull('operational_notes.booth_id')
                        ->orWhere('operational_notes.booth_id', $boothId);
                });
            })
            ->select('operational_notes.*')
            ->selectRaw('COALESCE(VEC_DISTANCE_COSINE(operational_notes.embedding, VEC_FromText(?)), 1.0) AS vec_dist', [$vecText])
            ->selectRaw(
                ($ftTerms !== ''
                    ? 'MATCH(operational_notes.title, operational_notes.content) AGAINST(? IN BOOLEAN MODE)'
                    : '0').' AS ft_score',
                $ftTerms !== '' ? [$ftTerms] : []
            )
            ->selectRaw('CASE WHEN operational_notes.title LIKE ? OR operational_notes.content LIKE ? THEN 1 ELSE 0 END AS kw_hit', [$likePattern, $likePattern])
            ->orderByRaw('(kw_hit * 1.5 + ft_score * 0.6 - COALESCE(VEC_DISTANCE_COSINE(operational_notes.embedding, VEC_FromText(?)), 1.0)) DESC', [$vecText])
            ->limit($limit)
            ->get();

        $notes = $noteRows->map(function (OperationalNote $note): array {
            return [
                'id' => $note->id,
                'title' => $note->title,
                'content' => $note->content,
                'category' => $note->category,
                'booth_name' => $note->booth?->name ?? 'Semua Booth',
                'is_resolved' => (bool) $note->is_resolved,
                'created_at' => $note->created_at?->format('d M Y'),
                'kw_hit' => (int) ($note->kw_hit ?? 0),
                'vec_dist' => round((float) ($note->vec_dist ?? 1.0), 4),
            ];
        })->values()->all();

        return [
            'query' => $trimmed,
            'menus' => $menus,
            'ingredients' => $ingredients,
            'notes' => $notes,
        ];
    }

    /** Portable LIKE-based fallback for SQLite/MySQL installations without MariaDB vectors. */
    protected function keywordSearch(string $query, int $ownerId, ?int $boothId, int $limit): array
    {
        $pattern = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $query).'%';

        $menuRows = Menu::query()->with(['category', 'recipes.ingredient'])
            ->where('owner_id', $ownerId)->where('is_active', true)
            ->where(fn ($q) => $q->where('name', 'like', $pattern)->orWhere('sku', 'like', $pattern)->orWhere('description', 'like', $pattern))
            ->limit($limit)->get();
        $readyMap = $boothId ? BoothReadyMenu::where('booth_id', $boothId)->pluck('ready_portions', 'menu_id') : collect();
        $menus = $menuRows->map(fn (Menu $menu) => [
            'id' => $menu->id, 'sku' => $menu->sku, 'name' => $menu->name,
            'category' => $menu->category?->name ?? 'Umum', 'fulfillment_type' => $menu->fulfillment_type,
            'selling_price' => (float) $menu->selling_price, 'calculated_hpp' => (float) $menu->calculated_hpp,
            'margin' => (float) $menu->selling_price - (float) $menu->calculated_hpp,
            'ready_portions' => $boothId && $menu->fulfillment_type === 'ready_batch' ? (int) $readyMap->get($menu->id, 0) : null,
            'description' => $menu->description, 'kw_hit' => 1, 'vec_dist' => 1.0,
        ])->values()->all();

        $ingredientRows = Ingredient::query()->with(['baseUnit', 'displayUnit'])
            ->where('owner_id', $ownerId)
            ->where(fn ($q) => $q->where('name', 'like', $pattern)->orWhere('sku', 'like', $pattern)->orWhere('description', 'like', $pattern))
            ->limit($limit)->get();
        $boothStockMap = $boothId ? BoothStock::where('booth_id', $boothId)->pluck('current_stock_base', 'ingredient_id') : collect();
        $ingredients = $ingredientRows->map(function (Ingredient $ing) use ($boothStockMap, $boothId): array {
            $whBase = (float) $ing->warehouse_stock_base;
            $boothBase = $boothId ? (float) $boothStockMap->get($ing->id, 0.0) : null;
            return [
                'id' => $ing->id, 'sku' => $ing->sku, 'name' => $ing->name, 'item_type' => $ing->item_type,
                'warehouse_stock_display' => $this->unitConversion->formatDisplay($ing, $whBase),
                'is_low_warehouse' => $whBase <= (float) $ing->min_warehouse_alert,
                'booth_stock_display' => $boothBase !== null ? $this->unitConversion->formatDisplay($ing, $boothBase) : null,
                'avg_cost_per_base_unit' => (float) $ing->avg_cost_per_base_unit,
                'base_unit_symbol' => $ing->baseUnit?->symbol ?? '', 'kw_hit' => 1, 'vec_dist' => 1.0,
            ];
        })->values()->all();

        $noteRows = OperationalNote::query()->with('booth')->where('owner_id', $ownerId)
            ->when($boothId, fn ($q) => $q->where(fn ($sub) => $sub->whereNull('booth_id')->orWhere('booth_id', $boothId)))
            ->where(fn ($q) => $q->where('title', 'like', $pattern)->orWhere('content', 'like', $pattern))
            ->limit($limit)->get();
        $notes = $noteRows->map(fn (OperationalNote $note) => [
            'id' => $note->id, 'title' => $note->title, 'content' => $note->content, 'category' => $note->category,
            'booth_name' => $note->booth?->name ?? 'Semua Booth', 'is_resolved' => (bool) $note->is_resolved,
            'created_at' => $note->created_at?->format('d M Y'), 'kw_hit' => 1, 'vec_dist' => 1.0,
        ])->values()->all();

        return ['query' => $query, 'menus' => $menus, 'ingredients' => $ingredients, 'notes' => $notes];
    }

    protected function buildFulltextQuery(string $query): string
    {
        $words = preg_split('/\s+/', preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $query) ?? '') ?: [];
        $tokens = array_filter(array_map('trim', $words), fn (string $w): bool => mb_strlen($w) >= 3);

        if (empty($tokens)) {
            return '';
        }

        return implode(' ', array_map(fn (string $w): string => $w.'*', array_slice($tokens, 0, 5)));
    }
}
