<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiDailyBriefing extends Model
{
    protected $fillable = [
        'booth_id',
        'recap_date',
        'summary_markdown',
        'restock_recommendations_json',
        'model_used',
    ];

    protected function casts(): array
    {
        return [
            'recap_date' => 'date',
            'restock_recommendations_json' => 'array',
        ];
    }

    public function booth(): BelongsTo
    {
        return $this->belongsTo(Booth::class);
    }
}
