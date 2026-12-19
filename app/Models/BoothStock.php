<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BoothStock extends Model
{
    protected $fillable = [
        'booth_id',
        'ingredient_id',
        'current_stock_base',
        'target_par_level_base',
        'ai_suggested_par_base',
        'last_restocked_at',
    ];

    protected function casts(): array
    {
        return [
            'current_stock_base' => 'decimal:4',
            'target_par_level_base' => 'decimal:4',
            'ai_suggested_par_base' => 'decimal:4',
            'last_restocked_at' => 'datetime',
        ];
    }

    public function booth(): BelongsTo
    {
        return $this->belongsTo(Booth::class);
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }
}
