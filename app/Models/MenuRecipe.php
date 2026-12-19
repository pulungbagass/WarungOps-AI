<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MenuRecipe extends Model
{
    protected $fillable = [
        'menu_id',
        'ingredient_id',
        'input_unit_id',
        'input_quantity',
        'quantity_base',
        'is_removable',
    ];

    protected function casts(): array
    {
        return [
            'input_quantity' => 'decimal:4',
            'quantity_base' => 'decimal:4',
            'is_removable' => 'boolean',
        ];
    }

    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class);
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    public function inputUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'input_unit_id');
    }
}
