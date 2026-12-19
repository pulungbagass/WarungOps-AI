<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Unit extends Model
{
    protected $fillable = [
        'name',
        'symbol',
        'category',
        'base_multiplier',
        'is_base_unit',
    ];

    protected function casts(): array
    {
        return [
            'base_multiplier' => 'decimal:6',
            'is_base_unit' => 'boolean',
        ];
    }

    public function ingredientsAsBase(): HasMany
    {
        return $this->hasMany(Ingredient::class, 'base_unit_id');
    }

    public function ingredientsAsDisplay(): HasMany
    {
        return $this->hasMany(Ingredient::class, 'display_unit_id');
    }

    public function customConversions(): HasMany
    {
        return $this->hasMany(IngredientUnitConversion::class, 'from_unit_id');
    }
}
