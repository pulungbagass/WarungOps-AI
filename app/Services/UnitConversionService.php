<?php

namespace App\Services;

use App\Models\Ingredient;
use App\Models\IngredientUnitConversion;
use App\Models\Menu;
use App\Models\Unit;
use InvalidArgumentException;

class UnitConversionService
{
    /**
     * Convert an input quantity from a given unit into the ingredient's base unit.
     */
    public function toBase(Ingredient $ingredient, float $quantity, Unit|int $fromUnit): float
    {
        $unit = $fromUnit instanceof Unit ? $fromUnit : Unit::findOrFail($fromUnit);
        $baseUnit = $ingredient->relationLoaded('baseUnit') ? $ingredient->baseUnit : $ingredient->baseUnit()->firstOrFail();

        if ((int) $unit->id === (int) $baseUnit->id) {
            return round($quantity, 4);
        }

        // Check custom per-ingredient unit conversion first (e.g., 1 bks = 500 gr, 1 btl = 600 ml)
        $custom = IngredientUnitConversion::where('ingredient_id', $ingredient->id)
            ->where('from_unit_id', $unit->id)
            ->first();

        if ($custom !== null) {
            return round($quantity * (float) $custom->conversion_factor, 4);
        }

        // Same physical category (e.g., kg -> gr, L -> ml, ons -> gr)
        if ($unit->category === $baseUnit->category && (float) $baseUnit->base_multiplier > 0) {
            $factor = (float) $unit->base_multiplier / (float) $baseUnit->base_multiplier;

            return round($quantity * $factor, 4);
        }

        throw new InvalidArgumentException(
            "Satuan [{$unit->symbol}] belum memiliki konversi ke satuan dasar [{$baseUnit->symbol}] untuk bahan \"{$ingredient->name}\"."
        );
    }

    /**
     * Convert a base-unit quantity into a target display unit (defaults to ingredient's display_unit).
     */
    public function fromBase(Ingredient $ingredient, float $quantityBase, Unit|int|null $toUnit = null): float
    {
        $unit = match (true) {
            $toUnit instanceof Unit => $toUnit,
            is_int($toUnit) => Unit::findOrFail($toUnit),
            default => $ingredient->relationLoaded('displayUnit')
                ? $ingredient->displayUnit
                : $ingredient->displayUnit()->firstOrFail(),
        };

        $baseUnit = $ingredient->relationLoaded('baseUnit') ? $ingredient->baseUnit : $ingredient->baseUnit()->firstOrFail();

        if ((int) $unit->id === (int) $baseUnit->id) {
            return round($quantityBase, 4);
        }

        $custom = IngredientUnitConversion::where('ingredient_id', $ingredient->id)
            ->where('from_unit_id', $unit->id)
            ->first();

        if ($custom !== null && (float) $custom->conversion_factor > 0) {
            return round($quantityBase / (float) $custom->conversion_factor, 4);
        }

        if ($unit->category === $baseUnit->category && (float) $unit->base_multiplier > 0) {
            $factor = (float) $baseUnit->base_multiplier / (float) $unit->base_multiplier;

            return round($quantityBase * $factor, 4);
        }

        return round($quantityBase, 4);
    }

    /**
     * Format a base quantity into human-readable display unit string.
     */
    public function formatDisplay(Ingredient $ingredient, float $quantityBase): string
    {
        $displayUnit = $ingredient->relationLoaded('displayUnit')
            ? $ingredient->displayUnit
            : $ingredient->displayUnit()->first();

        if (! $displayUnit) {
            return number_format($quantityBase, 2, ',', '.');
        }

        $converted = $this->fromBase($ingredient, $quantityBase, $displayUnit);
        $formatted = rtrim(rtrim(number_format($converted, 2, ',', '.'), '0'), ',');

        return ($formatted === '' ? '0' : $formatted).' '.$displayUnit->symbol;
    }

    /**
     * Deterministically recalculate and persist a menu's HPP from its recipe BOM.
     */
    public function recalculateMenuHpp(Menu $menu): float
    {
        $menu->load(['recipes.ingredient']);

        $hpp = 0.0;
        foreach ($menu->recipes as $recipe) {
            $avgCost = (float) ($recipe->ingredient?->avg_cost_per_base_unit ?? 0);
            $hpp += (float) $recipe->quantity_base * $avgCost;
        }

        $roundedHpp = round($hpp, 2);
        $menu->update(['calculated_hpp' => $roundedHpp]);

        return $roundedHpp;
    }

    /**
     * Cascade-update calculated_hpp for all menus using the given ingredient.
     */
    public function cascadeMenuHppForIngredient(Ingredient $ingredient): void
    {
        $menus = Menu::whereHas('recipes', function ($query) use ($ingredient): void {
            $query->where('ingredient_id', $ingredient->id);
        })->get();

        foreach ($menus as $menu) {
            $this->recalculateMenuHpp($menu);
        }
    }
}
