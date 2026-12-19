<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DailyBoothRecap extends Model
{
    protected $fillable = [
        'booth_id',
        'recap_date',
        'iso_year_week',
        'day_of_week',
        'is_holiday',
        'total_transactions',
        'total_revenue',
        'total_hpp_used',
        'total_operational_expense',
        'net_profit',
        'stock_variance_cost',
    ];

    protected function casts(): array
    {
        return [
            'recap_date' => 'date',
            'iso_year_week' => 'integer',
            'day_of_week' => 'integer',
            'is_holiday' => 'boolean',
            'total_transactions' => 'integer',
            'total_revenue' => 'decimal:2',
            'total_hpp_used' => 'decimal:2',
            'total_operational_expense' => 'decimal:2',
            'net_profit' => 'decimal:2',
            'stock_variance_cost' => 'decimal:2',
        ];
    }

    public function booth(): BelongsTo
    {
        return $this->belongsTo(Booth::class);
    }
}
