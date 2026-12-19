<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransactionItemModifier extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'transaction_item_id',
        'ingredient_id',
        'modifier_type',
        'input_unit_id',
        'input_quantity',
        'quantity_base_delta',
        'price_delta',
        'hpp_delta',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'input_quantity' => 'decimal:4',
            'quantity_base_delta' => 'decimal:4',
            'price_delta' => 'decimal:2',
            'hpp_delta' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }

    public function transactionItem(): BelongsTo
    {
        return $this->belongsTo(TransactionItem::class);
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
