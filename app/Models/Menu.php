<?php

namespace App\Models;

use App\Models\Concerns\HasVectorEmbedding;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Menu extends Model
{
    use HasVectorEmbedding, SoftDeletes;

    protected $fillable = [
        'owner_id',
        'category_id',
        'sku',
        'name',
        'description',
        'fulfillment_type',
        'selling_price',
        'calculated_hpp',
        'image_path',
        'is_active',
    ];

    protected $hidden = [
        'embedding',
    ];

    protected function casts(): array
    {
        return [
            'selling_price' => 'decimal:2',
            'calculated_hpp' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(MenuCategory::class, 'category_id');
    }

    public function recipes(): HasMany
    {
        return $this->hasMany(MenuRecipe::class);
    }

    public function boothReadyMenus(): HasMany
    {
        return $this->hasMany(BoothReadyMenu::class);
    }

    public function transactionItems(): HasMany
    {
        return $this->hasMany(TransactionItem::class);
    }
}
