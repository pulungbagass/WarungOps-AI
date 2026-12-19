<?php

namespace App\Services;

use App\Models\Ingredient;
use App\Models\Unit;
use App\Models\User;
use App\Models\WarehouseStockMovement;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class WarehouseService
{
    public function __construct(
        protected UnitConversionService $unitConversion
    ) {}

    /**
     * Record a warehouse stock purchase (purchase_in), update moving-average cost,
     * and cascade-update HPP on all dependent menus.
     */
    public function purchaseIn(
        Ingredient $ingredient,
        float $quantity,
        Unit|int $unit,
        float $totalCost,
        User $actor,
        ?string $note = null,
        bool $costIsTotal = true
    ): WarehouseStockMovement {
        if ($quantity <= 0) {
            throw new RuntimeException('Jumlah pembelian harus lebih dari 0.');
        }

        if ($totalCost < 0) {
            throw new RuntimeException('Biaya pembelian tidak boleh negatif.');
        }

        return DB::transaction(function () use ($ingredient, $quantity, $unit, $totalCost, $actor, $note, $costIsTotal): WarehouseStockMovement {
            /** @var Ingredient $locked */
            $locked = Ingredient::whereKey($ingredient->id)->lockForUpdate()->firstOrFail();

            $qtyBase = $this->unitConversion->toBase($locked, $quantity, $unit);
            if ($qtyBase <= 0) {
                throw new RuntimeException('Hasil konversi satuan dasar harus lebih dari 0.');
            }

            $addedTotalCost = $costIsTotal ? $totalCost : ($totalCost * $quantity);
            $existingStock = max(0.0, (float) $locked->warehouse_stock_base);
            $existingValue = $existingStock * (float) $locked->avg_cost_per_base_unit;
            $newStock = $existingStock + $qtyBase;

            $newAvgCost = $newStock > 0
                ? ($existingValue + $addedTotalCost) / $newStock
                : (float) $locked->avg_cost_per_base_unit;

            $locked->update([
                'warehouse_stock_base' => round($newStock, 4),
                'avg_cost_per_base_unit' => round($newAvgCost, 4),
            ]);

            $movement = WarehouseStockMovement::create([
                'ingredient_id' => $locked->id,
                'booth_id' => null,
                'user_id' => $actor->id,
                'type' => 'purchase_in',
                'quantity_base' => round($qtyBase, 4),
                'unit_cost' => round($addedTotalCost / $qtyBase, 2),
                'reference_note' => $note ?: 'Pembelian stok gudang',
                'created_at' => now(),
            ]);

            $this->unitConversion->cascadeMenuHppForIngredient($locked);

            return $movement;
        });
    }

    /**
     * Record a manual warehouse adjustment or waste.
     */
    public function adjustStock(
        Ingredient $ingredient,
        float $quantity,
        Unit|int $unit,
        string $type,
        User $actor,
        ?string $note = null
    ): WarehouseStockMovement {
        if (! in_array($type, ['adjustment', 'waste'], true)) {
            throw new RuntimeException('Tipe penyesuaian gudang tidak valid.');
        }

        if ($quantity == 0.0) {
            throw new RuntimeException('Jumlah penyesuaian tidak boleh 0.');
        }

        return DB::transaction(function () use ($ingredient, $quantity, $unit, $type, $actor, $note): WarehouseStockMovement {
            /** @var Ingredient $locked */
            $locked = Ingredient::whereKey($ingredient->id)->lockForUpdate()->firstOrFail();

            $qtyBase = $this->unitConversion->toBase($locked, abs($quantity), $unit);
            $delta = $type === 'waste' ? -$qtyBase : ($quantity < 0 ? -$qtyBase : $qtyBase);

            $newStock = (float) $locked->warehouse_stock_base + $delta;
            if ($newStock < -0.0001) {
                throw new RuntimeException("Stok gudang \"{$locked->name}\" tidak mencukupi untuk dikurangi.");
            }

            $locked->update([
                'warehouse_stock_base' => round(max(0.0, $newStock), 4),
            ]);

            return WarehouseStockMovement::create([
                'ingredient_id' => $locked->id,
                'booth_id' => null,
                'user_id' => $actor->id,
                'type' => $type,
                'quantity_base' => round($delta, 4),
                'unit_cost' => round((float) $locked->avg_cost_per_base_unit, 2),
                'reference_note' => $note ?: ($type === 'waste' ? 'Barang rusak/susut' : 'Penyesuaian stok gudang'),
                'created_at' => now(),
            ]);
        });
    }
}
