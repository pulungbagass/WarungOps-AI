<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserBoothAssignment extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'booth_id',
        'can_restock',
        'can_record_expense',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'can_restock' => 'boolean',
            'can_record_expense' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function booth(): BelongsTo
    {
        return $this->belongsTo(Booth::class);
    }
}
