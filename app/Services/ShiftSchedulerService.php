<?php

namespace App\Services;

use App\Models\Booth;
use App\Models\CashierShift;
use App\Models\OperationalNote;
use App\Models\Role;
use App\Models\ShiftLeaveRecord;
use App\Models\User;
use App\Models\UserBoothAssignment;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ShiftSchedulerService
{
    /**
     * Auto-generate cashier shifts fairly across assigned active cashiers for 7 or 30 days.
     */
    public function generateSchedule(
        Booth $booth,
        User $owner,
        string $startDate,
        int $days,
        string $openTime,
        int $totalHoursPerDay,
        int $shiftCount,
        int $overlapMinutes = 30
    ): int {
        if ((int) $booth->owner_id !== (int) $owner->id) {
            throw ValidationException::withMessages(['booth_id' => 'Booth tidak ditemukan dalam akun Anda.']);
        }

        $days = in_array($days, [7, 30], true) ? $days : max(1, min(31, $days));
        $shiftCount = max(1, min(6, $shiftCount));
        $totalHoursPerDay = max(1, min(24, $totalHoursPerDay));
        $overlapMinutes = max(0, min(120, $overlapMinutes));

        $cashiers = User::query()
            ->where('created_by', $owner->id)
            ->where('is_active', true)
            ->whereHas('role', fn ($q) => $q->where('name', Role::CASHIER))
            ->whereHas('boothAssignments', fn ($q) => $q->where('booth_id', $booth->id))
            ->orderBy('id')
            ->get();

        if ($cashiers->isEmpty()) {
            throw ValidationException::withMessages([
                'booth_id' => "Belum ada kasir aktif yang ditugaskan ke booth {$booth->code}. Tugaskan kasir terlebih dahulu di menu Booth & Kasir.",
            ]);
        }

        $start = Carbon::parse($startDate)->startOfDay();
        $baseMinutesPerShift = (int) floor(($totalHoursPerDay * 60) / $shiftCount);
        $cashierCount = $cashiers->count();

        return DB::transaction(function () use (
            $booth,
            $owner,
            $start,
            $days,
            $openTime,
            $baseMinutesPerShift,
            $shiftCount,
            $overlapMinutes,
            $cashiers,
            $cashierCount
        ): int {
            $created = 0;

            for ($d = 0; $d < $days; $d++) {
                $date = $start->copy()->addDays($d);
                $dateStr = $date->toDateString();

                // Remove only untouched 'scheduled' shifts before regenerating; preserve leave/swapped/off audit entries
                $preservedShiftNumbers = CashierShift::where('booth_id', $booth->id)
                    ->whereDate('shift_date', $dateStr)
                    ->where('status', '!=', 'scheduled')
                    ->lockForUpdate()
                    ->pluck('shift_number')
                    ->all();

                CashierShift::where('booth_id', $booth->id)
                    ->whereDate('shift_date', $dateStr)
                    ->where('status', 'scheduled')
                    ->delete();

                $openCarbon = Carbon::parse($dateStr.' '.substr($openTime, 0, 5).':00');

                for ($s = 0; $s < $shiftCount; $s++) {
                    $shiftNumber = $s + 1;
                    if (in_array($shiftNumber, $preservedShiftNumbers, true)) {
                        continue;
                    }

                    $startAt = $openCarbon->copy()->addMinutes($s * $baseMinutesPerShift);
                    $extraOverlap = ($s < $shiftCount - 1) ? $overlapMinutes : 0;
                    $endAt = $openCarbon->copy()->addMinutes((($s + 1) * $baseMinutesPerShift) + $extraOverlap);

                    // Cap end time inside same day if exceeding 23:59
                    if ($endAt->toDateString() !== $dateStr) {
                        $endAt = Carbon::parse($dateStr.' 23:59:00');
                    }

                    $cashier = $cashiers[($d + $s) % $cashierCount];

                    CashierShift::create([
                        'owner_id' => $owner->id,
                        'booth_id' => $booth->id,
                        'user_id' => $cashier->id,
                        'shift_date' => $dateStr,
                        'shift_number' => $shiftNumber,
                        'start_time' => $startAt->format('H:i:s'),
                        'end_time' => $endAt->format('H:i:s'),
                        'status' => 'scheduled',
                        'notes' => $extraOverlap > 0 ? "Overlap serah terima {$extraOverlap} menit" : null,
                    ]);

                    $created++;
                }
            }

            return $created;
        });
    }

    /**
     * Owner-recorded leave or shift swap with strict same-booth & overlap validation.
     *
     * @param  array{leave_type: string, reason: string, swap_with_user_id?: int|null}  $data
     */
    public function recordLeaveOrSwap(CashierShift $shift, User $owner, array $data): ShiftLeaveRecord
    {
        if ((int) $shift->owner_id !== (int) $owner->id) {
            throw ValidationException::withMessages(['shift' => 'Jadwal shift tidak ditemukan dalam akun Anda.']);
        }

        $leaveType = $data['leave_type'];
        $reason = trim((string) $data['reason']);
        $swapWithId = ! empty($data['swap_with_user_id']) ? (int) $data['swap_with_user_id'] : null;

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Alasan izin atau tukar shift wajib diisi.']);
        }

        $shiftDate = $shift->shift_date->copy()->startOfDay();
        $daysAhead = now()->startOfDay()->diffInDays($shiftDate, false);

        // Enforce sudden leave classification if < 7 days ahead and user tried planned
        if ($leaveType === 'planned' && $daysAhead < 7) {
            $leaveType = 'sudden';
        }

        // Sudden leave MUST have a replacement cashier from the same booth
        if ($leaveType === 'sudden' && ! $swapWithId) {
            throw ValidationException::withMessages([
                'swap_with_user_id' => 'Izin mendadak (< 7 hari) wajib memilih kasir pengganti dari booth yang sama.',
            ]);
        }

        return DB::transaction(function () use ($shift, $owner, $leaveType, $reason, $swapWithId, $shiftDate): ShiftLeaveRecord {
            $lockedShift = CashierShift::whereKey($shift->id)->lockForUpdate()->firstOrFail();
            $originalUserId = (int) $lockedShift->user_id;
            $swapWithUser = null;

            if ($swapWithId !== null) {
                if ($swapWithId === $originalUserId) {
                    throw ValidationException::withMessages([
                        'swap_with_user_id' => 'Kasir pengganti tidak boleh sama dengan kasir yang sedang bertugas.',
                    ]);
                }

                $swapWithUser = User::where('created_by', $owner->id)
                    ->where('is_active', true)
                    ->whereHas('role', fn ($q) => $q->where('name', Role::CASHIER))
                    ->find($swapWithId);

                if (! $swapWithUser) {
                    throw ValidationException::withMessages([
                        'swap_with_user_id' => 'Kasir pengganti tidak valid atau sedang nonaktif.',
                    ]);
                }

                $isAssignedToBooth = UserBoothAssignment::where('user_id', $swapWithUser->id)
                    ->where('booth_id', $lockedShift->booth_id)
                    ->exists();

                if (! $isAssignedToBooth) {
                    throw ValidationException::withMessages([
                        'swap_with_user_id' => "Tukar shift lintas booth ditolak: {$swapWithUser->name} belum memiliki akses ke booth ini.",
                    ]);
                }

                $hasOverlap = CashierShift::where('user_id', $swapWithUser->id)
                    ->whereDate('shift_date', $shiftDate->toDateString())
                    ->whereIn('status', ['scheduled', 'swapped'])
                    ->where('id', '!=', $lockedShift->id)
                    ->where('start_time', '<', $lockedShift->end_time)
                    ->where('end_time', '>', $lockedShift->start_time)
                    ->exists();

                if ($hasOverlap) {
                    throw ValidationException::withMessages([
                        'swap_with_user_id' => "{$swapWithUser->name} sudah memiliki jadwal shift yang bertabrakan pada jam tersebut.",
                    ]);
                }

                $lockedShift->update([
                    'original_user_id' => $lockedShift->original_user_id ?? $originalUserId,
                    'user_id' => $swapWithUser->id,
                    'status' => 'swapped',
                    'notes' => trim(($lockedShift->notes ? $lockedShift->notes.' · ' : '')."Tukar shift: {$reason}"),
                ]);

                $stabilityNote = "Booth aman — shift digantikan oleh {$swapWithUser->name}.";
            } else {
                $newStatus = $leaveType === 'off' ? 'off' : 'leave';
                $lockedShift->update([
                    'status' => $newStatus,
                    'notes' => trim(($lockedShift->notes ? $lockedShift->notes.' · ' : '')."{$reason}"),
                ]);

                $assignedCount = UserBoothAssignment::where('booth_id', $lockedShift->booth_id)
                    ->whereHas('user', fn ($q) => $q->where('created_by', $owner->id)->where('is_active', true))
                    ->count();

                $unavailableCount = CashierShift::where('booth_id', $lockedShift->booth_id)
                    ->whereDate('shift_date', $shiftDate->toDateString())
                    ->whereIn('status', ['leave', 'off'])
                    ->distinct('user_id')
                    ->count('user_id');

                $remainingBackup = max(0, $assignedCount - $unavailableCount);
                $stabilityNote = $remainingBackup >= 1
                    ? "Booth aman — cadangan cukup ({$remainingBackup} kasir tersedia)"
                    : 'Booth rawan — perlu perhatian (tidak ada kasir cadangan)';
            }

            return ShiftLeaveRecord::create([
                'owner_id' => $owner->id,
                'cashier_shift_id' => $lockedShift->id,
                'user_id' => $originalUserId,
                'leave_type' => $leaveType,
                'reason' => $reason,
                'swap_with_user_id' => $swapWithUser?->id,
                'booth_stability_note' => $stabilityNote,
                'recorded_by' => $owner->id,
            ]);
        });
    }

    /**
     * Compact H-1, H, and H+1 schedule strip summary for Owner Dashboard.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getDateStripSummary(int $ownerId, ?int $boothId = null): array
    {
        $dates = [
            ['key' => 'yesterday', 'label' => 'Kemarin (H-1)', 'date' => now()->subDay()->startOfDay()],
            ['key' => 'today', 'label' => 'Hari Ini (H)', 'date' => now()->startOfDay()],
            ['key' => 'tomorrow', 'label' => 'Besok (H+1)', 'date' => now()->addDay()->startOfDay()],
        ];

        $dateStrings = array_map(fn (array $d): string => $d['date']->toDateString(), $dates);

        $shiftsQuery = CashierShift::with(['booth', 'cashier'])
            ->where('owner_id', $ownerId)
            ->whereIn('shift_date', $dateStrings)
            ->orderBy('start_time');

        $notesQuery = OperationalNote::where('owner_id', $ownerId)
            ->where(function ($q) use ($dateStrings): void {
                $q->whereIn(DB::raw('DATE(remind_at)'), $dateStrings)
                    ->orWhereIn(DB::raw('DATE(created_at)'), $dateStrings);
            });

        if ($boothId) {
            $shiftsQuery->where('booth_id', $boothId);
            $notesQuery->where(function ($q) use ($boothId): void {
                $q->where('booth_id', $boothId)->orWhereNull('booth_id');
            });
        }

        $allShifts = $shiftsQuery->get();
        $allNotes = $notesQuery->get();

        $shiftIds = $allShifts->pluck('id')->all();
        $leaveCountsByShift = empty($shiftIds)
            ? collect()
            : ShiftLeaveRecord::where('owner_id', $ownerId)
                ->whereIn('cashier_shift_id', $shiftIds)
                ->get()
                ->groupBy('cashier_shift_id');

        return array_map(function (array $entry) use ($allShifts, $allNotes, $leaveCountsByShift): array {
            $dateStr = $entry['date']->toDateString();

            $dayShifts = $allShifts->filter(
                fn (CashierShift $s): bool => $s->shift_date->toDateString() === $dateStr
            );

            $onDutyByBooth = $dayShifts
                ->whereIn('status', ['scheduled', 'swapped'])
                ->groupBy(fn (CashierShift $s): string => $s->booth?->code ?? 'BOOTH')
                ->map(fn ($group): string => $group->pluck('cashier.name')->filter()->unique()->implode(', '))
                ->all();

            $leaveSwapCount = $dayShifts
                ->filter(fn (CashierShift $s): bool => in_array($s->status, ['leave', 'swapped', 'off'], true) || $leaveCountsByShift->has($s->id))
                ->count();

            $notesCount = $allNotes->filter(function (OperationalNote $n) use ($dateStr): bool {
                $remindDate = $n->remind_at?->toDateString();
                $createdDate = $n->created_at?->toDateString();

                return $remindDate === $dateStr || $createdDate === $dateStr;
            })->count();

            return [
                'key' => $entry['key'],
                'label' => $entry['label'],
                'date_str' => $dateStr,
                'date_display' => $entry['date']->translatedFormat('D, d M Y'),
                'on_duty_by_booth' => $onDutyByBooth,
                'total_shifts' => $dayShifts->whereIn('status', ['scheduled', 'swapped'])->count(),
                'leave_swap_count' => $leaveSwapCount,
                'notes_count' => $notesCount,
                'detail_url' => route('owner.calendar.show', ['date' => $dateStr]),
            ];
        }, $dates);
    }
}
