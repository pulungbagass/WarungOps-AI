<?php

namespace App\Models;

use App\Models\Concerns\HasVectorEmbedding;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OperationalNote extends Model
{
    use HasVectorEmbedding;

    protected $fillable = [
        'owner_id',
        'booth_id',
        'category',
        'title',
        'content',
        'is_resolved',
    ];

    protected $hidden = [
        'embedding',
    ];

    protected function casts(): array
    {
        return [
            'is_resolved' => 'boolean',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function booth(): BelongsTo
    {
        return $this->belongsTo(Booth::class);
    }
}
