<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TransactionItem extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'transaction_id',
        'menu_id',
        'menu_name_snapshot',
        'quantity',
        'base_unit_price',
        'modifiers_total_price',
        'final_unit_price',
        'final_unit_hpp',
        'subtotal',
        'notes',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'base_unit_price' => 'decimal:2',
            'modifiers_total_price' => 'decimal:2',
            'final_unit_price' => 'decimal:2',
            'final_unit_hpp' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class);
    }

    public function modifiers(): HasMany
    {
        return $this->hasMany(TransactionItemModifier::class);
    }
}
