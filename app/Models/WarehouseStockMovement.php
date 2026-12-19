<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WarehouseStockMovement extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'ingredient_id',
        'booth_id',
        'user_id',
        'type',
        'quantity_base',
        'unit_cost',
        'reference_note',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity_base' => 'decimal:4',
            'unit_cost' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    public function booth(): BelongsTo
    {
        return $this->belongsTo(Booth::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
