<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BoothStockOpname extends Model
{
    protected $fillable = [
        'booth_id',
        'ingredient_id',
        'recorded_by',
        'opname_date',
        'system_stock_base',
        'actual_stock_base',
        'variance_base',
        'unit_cost_snapshot',
        'variance_cost',
        'reason',
    ];

    protected function casts(): array
    {
        return [
            'opname_date' => 'date',
            'system_stock_base' => 'decimal:4',
            'actual_stock_base' => 'decimal:4',
            'variance_base' => 'decimal:4',
            'unit_cost_snapshot' => 'decimal:4',
            'variance_cost' => 'decimal:2',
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

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
