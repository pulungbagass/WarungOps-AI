<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Booth extends Model
{
    protected $fillable = [
        'owner_id',
        'code',
        'name',
        'business_mode',
        'address',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(UserBoothAssignment::class);
    }

    public function assignedUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_booth_assignments')
            ->withPivot(['can_restock', 'can_record_expense', 'created_at']);
    }

    public function stocks(): HasMany
    {
        return $this->hasMany(BoothStock::class);
    }

    public function readyMenus(): HasMany
    {
        return $this->hasMany(BoothReadyMenu::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(BoothExpense::class);
    }

    public function dailyRecaps(): HasMany
    {
        return $this->hasMany(DailyBoothRecap::class);
    }

    public function aiBriefings(): HasMany
    {
        return $this->hasMany(AiDailyBriefing::class);
    }

    public function operationalNotes(): HasMany
    {
        return $this->hasMany(OperationalNote::class);
    }

    public function shifts(): HasMany
    {
        return $this->hasMany(CashierShift::class);
    }

    public function warehouseMovements(): HasMany
    {
        return $this->hasMany(WarehouseStockMovement::class);
    }
}
