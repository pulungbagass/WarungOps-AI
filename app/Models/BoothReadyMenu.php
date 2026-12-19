<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BoothReadyMenu extends Model
{
    public const CREATED_AT = null;

    protected $fillable = [
        'booth_id',
        'menu_id',
        'ready_portions',
        'target_ready_portions',
    ];

    protected function casts(): array
    {
        return [
            'ready_portions' => 'integer',
            'target_ready_portions' => 'integer',
            'updated_at' => 'datetime',
        ];
    }

    public function booth(): BelongsTo
    {
        return $this->belongsTo(Booth::class);
    }

    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class);
    }
}
