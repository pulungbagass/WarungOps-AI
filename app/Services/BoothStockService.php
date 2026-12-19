<?php

namespace App\Services;

use App\Models\Booth;
use App\Models\BoothReadyMenu;
use App\Models\BoothStock;
use App\Models\BoothStockOpname;
use App\Models\Ingredient;
use App\Models\Menu;
use App\Models\Unit;
use App\Models\User;
use App\Models\WarehouseStockMovement;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class BoothStockService
{
    public function __construct(
        protected UnitConversionService $unitConversion,
        protected RecapService $recapService
    ) {}

    /**
     * 1-Click Auto-Restock:
     * For every BoothStock item in this booth where current_stock_base < target_par_level_base,
     * transfers up to available warehouse stock, increments booth stock, and logs movements.
     *
     * @return array{restocked_count: int, items: array<int, array<string, mixed>>, warnings: array<int, string>}
     */
    public function autoRestockBooth(Booth $booth, User $actor): array
    {
        return DB::transaction(function () use ($booth, $actor): array {
            $boothStocks = BoothStock::where('booth_id', $booth->id)
                ->with('ingredient.displayUnit', 'ingredient.baseUnit')
                ->lockForUpdate()
                ->get();

            $restockedItems = [];
            $warnings = [];

            foreach ($boothStocks as $boothStock) {
                $needed = round((float) $boothStock->target_par_level_base - (float) $boothStock->current_stock_base, 4);

                if ($needed <= 0.0001) {
                    continue;
                }

                /** @var Ingredient $ingredient */
                $ingredient = Ingredient::whereKey($boothStock->ingredient_id)->lockForUpdate()->firstOrFail();
                $available = max(0.0, (float) $ingredient->warehouse_stock_base);

                if ($available <= 0.0001) {
                    $warnings[] = "Stok gudang untuk \"{$ingredient->name}\" kosong (0).";
                    continue;
                }

                $transfer = round(min($needed, $available), 4);

                $ingredient->update([
                    'warehouse_stock_base' => round($available - $transfer, 4),
                ]);

                $boothStock->update([
                    'current_stock_base' => round((float) $boothStock->current_stock_base + $transfer, 4),
                    'last_restocked_at' => now(),
                ]);

                WarehouseStockMovement::create([
                    'ingredient_id' => $ingredient->id,
                    'booth_id' => $booth->id,
                    'user_id' => $actor->id,
                    'type' => 'booth_auto_restock',
                    'quantity_base' => -$transfer,
                    'unit_cost' => round((float) $ingredient->avg_cost_per_base_unit, 2),
                    'reference_note' => "Auto-restock ke {$booth->name} ({$booth->code})",
                    'created_at' => now(),
                ]);

                if ($transfer < $needed) {
                    $warnings[] = "Stok gudang \"{$ingredient->name}\" terbatas: hanya terkirim ".$this->unitConversion->formatDisplay($ingredient, $transfer).'.';
                }

                $restockedItems[] = [
                    'ingredient_id' => $ingredient->id,
                    'name' => $ingredient->name,
                    'transferred_base' => $transfer,
                    'transferred_display' => $this->unitConversion->formatDisplay($ingredient, $transfer),
                ];
            }

            return [
                'restocked_count' => count($restockedItems),
                'items' => $restockedItems,
                'warnings' => $warnings,
            ];
        });
    }

    /**
     * Manual transfer of a specific ingredient from Central Warehouse to a Booth.
     */
    public function manualRestock(
        Booth $booth,
        Ingredient $ingredient,
        float $quantity,
        Unit|int $unit,
        User $actor,
        ?string $note = null
    ): BoothStock {
        if ($quantity <= 0) {
            throw new RuntimeException('Jumlah restock harus lebih dari 0.');
        }

        return DB::transaction(function () use ($booth, $ingredient, $quantity, $unit, $actor, $note): BoothStock {
            /** @var Ingredient $lockedIngredient */
            $lockedIngredient = Ingredient::whereKey($ingredient->id)->lockForUpdate()->firstOrFail();

            $qtyBase = $this->unitConversion->toBase($lockedIngredient, $quantity, $unit);
            $available = (float) $lockedIngredient->warehouse_stock_base;

            if ($available + 0.0001 < $qtyBase) {
                throw new RuntimeException(
                    "Stok gudang \"{$lockedIngredient->name}\" tidak cukup. Tersedia: "
                    .$this->unitConversion->formatDisplay($lockedIngredient, $available)
                );
            }

            $lockedIngredient->update([
                'warehouse_stock_base' => round(max(0.0, $available - $qtyBase), 4),
            ]);

            $boothStock = BoothStock::where('booth_id', $booth->id)
                ->where('ingredient_id', $lockedIngredient->id)
                ->lockForUpdate()
                ->first();

            if (! $boothStock) {
                $boothStock = BoothStock::create([
                    'booth_id' => $booth->id,
                    'ingredient_id' => $lockedIngredient->id,
                    'current_stock_base' => round($qtyBase, 4),
                    'target_par_level_base' => round($qtyBase, 4),
                    'last_restocked_at' => now(),
                ]);
            } else {
                $boothStock->update([
                    'current_stock_base' => round((float) $boothStock->current_stock_base + $qtyBase, 4),
                    'last_restocked_at' => now(),
                ]);
            }

            WarehouseStockMovement::create([
                'ingredient_id' => $lockedIngredient->id,
                'booth_id' => $booth->id,
                'user_id' => $actor->id,
                'type' => 'booth_manual_restock',
                'quantity_base' => -$qtyBase,
                'unit_cost' => round((float) $lockedIngredient->avg_cost_per_base_unit, 2),
                'reference_note' => $note ?: "Restock manual ke {$booth->name}",
                'created_at' => now(),
            ]);

            return $boothStock->fresh();
        });
    }

    /**
     * Return unused stock from a Booth back to Central Warehouse.
     */
    public function returnToWarehouse(
        Booth $booth,
        Ingredient $ingredient,
        float $quantity,
        Unit|int $unit,
        User $actor,
        ?string $note = null
    ): BoothStock {
        if ($quantity <= 0) {
            throw new RuntimeException('Jumlah retur harus lebih dari 0.');
        }

        return DB::transaction(function () use ($booth, $ingredient, $quantity, $unit, $actor, $note): BoothStock {
            /** @var Ingredient $lockedIngredient */
            $lockedIngredient = Ingredient::whereKey($ingredient->id)->lockForUpdate()->firstOrFail();
            $qtyBase = $this->unitConversion->toBase($lockedIngredient, $quantity, $unit);

            $boothStock = BoothStock::where('booth_id', $booth->id)
                ->where('ingredient_id', $lockedIngredient->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((float) $boothStock->current_stock_base + 0.0001 < $qtyBase) {
                throw new RuntimeException("Stok booth \"{$lockedIngredient->name}\" tidak mencukupi untuk retur.");
            }

            $boothStock->update([
                'current_stock_base' => round(max(0.0, (float) $boothStock->current_stock_base - $qtyBase), 4),
            ]);

            $lockedIngredient->update([
                'warehouse_stock_base' => round((float) $lockedIngredient->warehouse_stock_base + $qtyBase, 4),
            ]);

            WarehouseStockMovement::create([
                'ingredient_id' => $lockedIngredient->id,
                'booth_id' => $booth->id,
                'user_id' => $actor->id,
                'type' => 'booth_return',
                'quantity_base' => $qtyBase,
                'unit_cost' => round((float) $lockedIngredient->avg_cost_per_base_unit, 2),
                'reference_note' => $note ?: "Retur stok dari {$booth->name}",
                'created_at' => now(),
            ]);

            return $boothStock->fresh();
        });
    }

    /**
     * Cook / Prep Ready Batch: deducts raw ingredients from booth_stocks according to menu_recipes
     * and increments booth_ready_menus.ready_portions.
     */
    public function prepReadyBatch(Booth $booth, Menu $menu, int $portions, User $actor): BoothReadyMenu
    {
        if ($menu->fulfillment_type !== 'ready_batch') {
            throw new RuntimeException("Menu \"{$menu->name}\" bukan tipe Ready-Batch.");
        }

        if ($portions <= 0) {
            throw new RuntimeException('Jumlah porsi produksi harus minimal 1.');
        }

        return DB::transaction(function () use ($booth, $menu, $portions): BoothReadyMenu {
            $menu->load(['recipes.ingredient.displayUnit', 'recipes.ingredient.baseUnit']);

            if ($menu->recipes->isEmpty()) {
                throw new RuntimeException("Menu \"{$menu->name}\" belum memiliki resep bahan baku.");
            }

            foreach ($menu->recipes as $recipe) {
                $neededBase = round((float) $recipe->quantity_base * $portions, 4);

                $boothStock = BoothStock::where('booth_id', $booth->id)
                    ->where('ingredient_id', $recipe->ingredient_id)
                    ->lockForUpdate()
                    ->first();

                $current = (float) ($boothStock?->current_stock_base ?? 0);

                if ($current + 0.0001 < $neededBase) {
                    $ing = $recipe->ingredient;
                    throw new RuntimeException(
                        "Stok booth untuk \"{$ing->name}\" tidak cukup untuk masak {$portions} porsi. "
                        .'Butuh: '.$this->unitConversion->formatDisplay($ing, $neededBase)
                        .', Sisa: '.$this->unitConversion->formatDisplay($ing, $current)
                    );
                }

                $boothStock->update([
                    'current_stock_base' => round(max(0.0, $current - $neededBase), 4),
                ]);
            }

            $readyMenu = BoothReadyMenu::where('booth_id', $booth->id)
                ->where('menu_id', $menu->id)
                ->lockForUpdate()
                ->first();

            if (! $readyMenu) {
                $readyMenu = BoothReadyMenu::create([
                    'booth_id' => $booth->id,
                    'menu_id' => $menu->id,
                    'ready_portions' => $portions,
                    'target_ready_portions' => max($portions, 10),
                ]);
            } else {
                $readyMenu->update([
                    'ready_portions' => $readyMenu->ready_portions + $portions,
                ]);
            }

            return $readyMenu->fresh();
        });
    }

    /**
     * Stok Opname (Cek Fisik): bandingkan stok fisik dengan stok sistem, simpan jejak audit,
     * sinkronkan stok booth ke hasil hitung fisik, lalu hitung ulang rekap harian
     * (stock_variance_cost ikut mengurangi laba bersih).
     *
     * Seluruh perhitungan deterministik (PHP) di dalam DB::transaction + lockForUpdate.
     *
     * @param  array<int, array{ingredient_id: int|string, actual_quantity: float|int|string, unit_id: int|string, reason?: string|null}>  $items
     * @return array{records: int, total_variance_cost: float, items: array<int, array<string, mixed>>}
     */
    public function recordStockOpname(Booth $booth, User $user, array $items, ?string $opnameDate = null): array
    {
        if (empty($items)) {
            throw new RuntimeException('Tidak ada item stok yang dihitung. Isi minimal satu bahan.');
        }

        $date = $opnameDate ? Carbon::parse($opnameDate)->startOfDay() : now()->startOfDay();
        if ($date->isFuture()) {
            throw new RuntimeException('Tanggal stok opname tidak boleh di masa depan.');
        }

        return DB::transaction(function () use ($booth, $user, $items, $date): array {
            $results = [];
            $totalCost = 0.0;

            foreach ($items as $item) {
                $ingredientId = (int) ($item['ingredient_id'] ?? 0);
                $actualInput = (float) ($item['actual_quantity'] ?? 0);

                if ($actualInput < 0) {
                    throw new RuntimeException('Jumlah stok fisik tidak boleh negatif.');
                }

                /** @var Ingredient $ingredient */
                $ingredient = Ingredient::where('owner_id', $booth->owner_id)
                    ->whereKey($ingredientId)
                    ->lockForUpdate()
                    ->firstOrFail();

                $unitId = (int) ($item['unit_id'] ?? $ingredient->base_unit_id);
                $actualBase = round($this->unitConversion->toBase($ingredient, $actualInput, $unitId), 4);

                /** @var BoothStock|null $boothStock */
                $boothStock = BoothStock::where('booth_id', $booth->id)
                    ->where('ingredient_id', $ingredient->id)
                    ->lockForUpdate()
                    ->first();

                $systemBase = round((float) ($boothStock?->current_stock_base ?? 0), 4);
                $varianceBase = round($actualBase - $systemBase, 4);
                $unitCost = round((float) $ingredient->avg_cost_per_base_unit, 4);

                // Positif = kerugian (susut); negatif = surplus.
                $varianceCost = round(-$varianceBase * $unitCost, 2);

                BoothStockOpname::create([
                    'booth_id' => $booth->id,
                    'ingredient_id' => $ingredient->id,
                    'recorded_by' => $user->id,
                    'opname_date' => $date->toDateString(),
                    'system_stock_base' => $systemBase,
                    'actual_stock_base' => $actualBase,
                    'variance_base' => $varianceBase,
                    'unit_cost_snapshot' => $unitCost,
                    'variance_cost' => $varianceCost,
                    'reason' => filled($item['reason'] ?? null) ? mb_substr(trim((string) $item['reason']), 0, 150) : null,
                ]);

                if ($boothStock) {
                    $boothStock->update(['current_stock_base' => $actualBase]);
                } else {
                    BoothStock::create([
                        'booth_id' => $booth->id,
                        'ingredient_id' => $ingredient->id,
                        'current_stock_base' => $actualBase,
                        'target_par_level_base' => 0,
                    ]);
                }

                $totalCost += $varianceCost;
                $results[] = [
                    'ingredient_id' => $ingredient->id,
                    'name' => $ingredient->name,
                    'system_display' => $this->unitConversion->formatDisplay($ingredient, $systemBase),
                    'actual_display' => $this->unitConversion->formatDisplay($ingredient, $actualBase),
                    'variance_base' => $varianceBase,
                    'variance_cost' => $varianceCost,
                ];
            }

            $this->recapService->syncDailyRecap($booth, $date);

            return [
                'records' => count($results),
                'total_variance_cost' => round($totalCost, 2),
                'items' => $results,
            ];
        });
    }
}
