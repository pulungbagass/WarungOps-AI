<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShiftLeaveRecord extends Model
{
    protected $fillable = [
        'owner_id',
        'cashier_shift_id',
        'user_id',
        'leave_type',
        'reason',
        'swap_with_user_id',
        'booth_stability_note',
        'recorded_by',
    ];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(CashierShift::class, 'cashier_shift_id');
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function swapWith(): BelongsTo
    {
        return $this->belongsTo(User::class, 'swap_with_user_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function typeLabel(): string
    {
        return match ($this->leave_type) {
            'planned' => 'Cuti Terencana',
            'sudden' => 'Izin Mendadak',
            'off' => 'Libur',
            default => ucfirst((string) $this->leave_type),
        };
    }
}
