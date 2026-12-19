<?php

namespace App\Models;

use App\Models\Concerns\HasVectorEmbedding;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Ingredient extends Model
{
    use HasVectorEmbedding, SoftDeletes;

    protected $fillable = [
        'owner_id',
        'sku',
        'name',
        'item_type',
        'description',
        'base_unit_id',
        'display_unit_id',
        'warehouse_stock_base',
        'min_warehouse_alert',
        'avg_cost_per_base_unit',
        'default_addon_price',
    ];

    protected $hidden = [
        'embedding',
    ];

    protected function casts(): array
    {
        return [
            'warehouse_stock_base' => 'decimal:4',
            'min_warehouse_alert' => 'decimal:4',
            'avg_cost_per_base_unit' => 'decimal:4',
            'default_addon_price' => 'decimal:2',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function baseUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'base_unit_id');
    }

    public function displayUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'display_unit_id');
    }

    public function unitConversions(): HasMany
    {
        return $this->hasMany(IngredientUnitConversion::class);
    }

    public function warehouseMovements(): HasMany
    {
        return $this->hasMany(WarehouseStockMovement::class);
    }

    public function menuRecipes(): HasMany
    {
        return $this->hasMany(MenuRecipe::class);
    }

    public function boothStocks(): HasMany
    {
        return $this->hasMany(BoothStock::class);
    }
}
