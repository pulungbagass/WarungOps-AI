<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CashierShift extends Model
{
    protected $fillable = [
        'owner_id',
        'booth_id',
        'user_id',
        'shift_date',
        'shift_number',
        'start_time',
        'end_time',
        'status',
        'original_user_id',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'shift_date' => 'date',
            'shift_number' => 'integer',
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

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function originalCashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'original_user_id');
    }

    public function leaveRecords(): HasMany
    {
        return $this->hasMany(ShiftLeaveRecord::class, 'cashier_shift_id');
    }

    public function timeRangeLabel(): string
    {
        return substr((string) $this->start_time, 0, 5).'–'.substr((string) $this->end_time, 0, 5);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'scheduled' => 'Terjadwal',
            'swapped' => 'Ditukar',
            'leave' => 'Izin / Cuti',
            'off' => 'Libur',
            default => ucfirst((string) $this->status),
        };
    }
}
