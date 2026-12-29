<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Booth;
use App\Models\CashierShift;
use App\Models\OperationalNote;
use App\Models\Role;
use App\Models\ShiftLeaveRecord;
use App\Models\User;
use App\Services\ShiftSchedulerService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CalendarController extends Controller
{
    public function __construct(
        protected ShiftSchedulerService $scheduler
    ) {}

    public function index(Request $request): View
    {
        $owner = $request->user();
        $booths = Booth::where('owner_id', $owner->id)->orderBy('code')->get();

        $viewMode = $request->query('view') === 'week' ? 'week' : 'month';
        $categoryFilter = in_array($request->query('category'), ['all', 'shift', 'leave', 'note'], true)
            ? (string) $request->query('category')
            : 'all';

        $selectedBoothId = $request->query('booth_id') ? (int) $request->query('booth_id') : null;
        if ($selectedBoothId && ! $booths->firstWhere('id', $selectedBoothId)) {
            $selectedBoothId = null;
        }

        $anchorRaw = $request->query('date');
        try {
            $anchor = $anchorRaw ? Carbon::parse((string) $anchorRaw)->startOfDay() : now()->startOfDay();
        } catch (\Throwable) {
            $anchor = now()->startOfDay();
        }

        if ($viewMode === 'week') {
            $gridStart = $anchor->copy()->startOfWeek(Carbon::MONDAY);
            $gridEnd = $gridStart->copy()->addDays(6);
            $periodLabel = $gridStart->translatedFormat('d M').' – '.$gridEnd->translatedFormat('d M Y');
            $prevDate = $gridStart->copy()->subWeek()->toDateString();
            $nextDate = $gridStart->copy()->addWeek()->toDateString();
        } else {
            $monthStart = $anchor->copy()->startOfMonth();
            $monthEnd = $anchor->copy()->endOfMonth();
            $gridStart = $monthStart->copy()->startOfWeek(Carbon::MONDAY);
            $gridEnd = $monthEnd->copy()->endOfWeek(Carbon::SUNDAY);
            $periodLabel = $monthStart->translatedFormat('F Y');
            $prevDate = $monthStart->copy()->subMonth()->toDateString();
            $nextDate = $monthStart->copy()->addMonth()->toDateString();
        }

        $startStr = $gridStart->toDateString();
        $endStr = $gridEnd->toDateString();

        $shiftsQuery = CashierShift::with(['booth', 'cashier', 'originalCashier'])
            ->where('owner_id', $owner->id)
            ->whereBetween('shift_date', [$startStr, $endStr])
            ->orderBy('shift_date')
            ->orderBy('start_time');

        $notesQuery = OperationalNote::with('booth')
            ->where('owner_id', $owner->id)
            ->where(function ($q) use ($startStr, $endStr): void {
                $q->whereBetween(DB::raw('DATE(remind_at)'), [$startStr, $endStr])
                    ->orWhereBetween(DB::raw('DATE(created_at)'), [$startStr, $endStr]);
            });

        if ($selectedBoothId) {
            $shiftsQuery->where('booth_id', $selectedBoothId);
            $notesQuery->where(function ($q) use ($selectedBoothId): void {
                $q->where('booth_id', $selectedBoothId)->orWhereNull('booth_id');
            });
        }

        $shifts = $shiftsQuery->get();
        $notes = $notesQuery->get();

        // Build unified chip array per day
        $days = [];
        $cursor = $gridStart->copy();
        while ($cursor->lte($gridEnd)) {
            $dateStr = $cursor->toDateString();
            $chips = [];

            if (in_array($categoryFilter, ['all', 'shift'], true)) {
                foreach ($shifts->filter(fn (CashierShift $s): bool => $s->shift_date->toDateString() === $dateStr && $s->status === 'scheduled') as $s) {
                    $chips[] = [
                        'kind' => 'shift',
                        'label' => ($s->booth?->code ?? '').' · '.explode(' ', (string) $s->cashier?->name)[0].' ('.substr((string) $s->start_time, 0, 5).')',
                    ];
                }
            }

            if (in_array($categoryFilter, ['all', 'leave'], true)) {
                foreach ($shifts->filter(fn (CashierShift $s): bool => $s->shift_date->toDateString() === $dateStr && in_array($s->status, ['leave', 'swapped', 'off'], true)) as $s) {
                    $chips[] = [
                        'kind' => $s->status === 'swapped' ? 'swapped' : 'leave',
                        'label' => $s->statusLabel().': '.explode(' ', (string) $s->cashier?->name)[0],
                    ];
                }
            }

            if (in_array($categoryFilter, ['all', 'note'], true)) {
                foreach ($notes->filter(function (OperationalNote $n) use ($dateStr): bool {
                    return $n->remind_at?->toDateString() === $dateStr || $n->created_at?->toDateString() === $dateStr;
                }) as $n) {
                    $prefix = $n->remind_at?->toDateString() === $dateStr ? '⏰ ' : '';
                    $chips[] = [
                        'kind' => 'note',
                        'label' => $prefix.$n->title,
                    ];
                }
            }

            $days[] = [
                'date_str' => $dateStr,
                'day_num' => $cursor->day,
                'day_name' => $cursor->translatedFormat('D'),
                'is_today' => $cursor->isToday(),
                'in_month' => $viewMode === 'week' || $cursor->month === $anchor->month,
                'chips' => $chips,
                'visible_chips' => array_slice($chips, 0, 3),
                'overflow_count' => max(0, count($chips) - 3),
            ];

            $cursor->addDay();
        }

        return view('owner.calendar', compact(
            'booths',
            'viewMode',
            'categoryFilter',
            'selectedBoothId',
            'anchor',
            'periodLabel',
            'prevDate',
            'nextDate',
            'days'
        ));
    }

    public function showDate(Request $request, string $date): View
    {
        $owner = $request->user();

        try {
            $targetDate = Carbon::createFromFormat('Y-m-d', $date)->startOfDay();
        } catch (\Throwable) {
            abort(404);
        }

        $dateStr = $targetDate->toDateString();
        $booths = Booth::where('owner_id', $owner->id)->orderBy('code')->get();

        $shifts = CashierShift::with(['booth', 'cashier', 'originalCashier'])
            ->where('owner_id', $owner->id)
            ->whereDate('shift_date', $dateStr)
            ->orderBy('booth_id')
            ->orderBy('shift_number')
            ->get();

        $shiftsByBooth = $shifts->groupBy('booth_id');

        $leaveRecords = ShiftLeaveRecord::with(['shift.booth', 'cashier', 'swapWith'])
            ->where('owner_id', $owner->id)
            ->whereHas('shift', fn ($q) => $q->whereDate('shift_date', $dateStr))
            ->latest()
            ->get();

        $notes = OperationalNote::with('booth')
            ->where('owner_id', $owner->id)
            ->where(function ($q) use ($dateStr): void {
                $q->whereDate('remind_at', $dateStr)
                    ->orWhereDate('created_at', $dateStr);
            })
            ->orderBy('is_resolved')
            ->latest()
            ->get();

        $cashiers = User::with('boothAssignments')
            ->where('created_by', $owner->id)
            ->where('is_active', true)
            ->whereHas('role', fn ($q) => $q->where('name', Role::CASHIER))
            ->orderBy('name')
            ->get()
            ->map(fn (User $c): array => [
                'id' => $c->id,
                'name' => $c->name,
                'booth_ids' => $c->boothAssignments->pluck('booth_id')->map(fn ($id): int => (int) $id)->values()->all(),
            ])
            ->values();

        return view('owner.calendar-day', compact(
            'targetDate',
            'dateStr',
            'booths',
            'shifts',
            'shiftsByBooth',
            'leaveRecords',
            'notes',
            'cashiers'
        ));
    }

    public function generateShifts(Request $request): RedirectResponse
    {
        $owner = $request->user();

        $validated = $request->validate([
            'booth_id' => ['required', 'integer'],
            'start_date' => ['required', 'date'],
            'days' => ['required', 'integer', 'in:7,30'],
            'open_time' => ['required', 'date_format:H:i'],
            'total_hours_per_day' => ['required', 'integer', 'min:1', 'max:24'],
            'shift_count' => ['required', 'integer', 'min:1', 'max:6'],
            'overlap_minutes' => ['required', 'integer', 'min:0', 'max:120'],
        ]);

        $booth = Booth::where('owner_id', $owner->id)->findOrFail($validated['booth_id']);

        $created = $this->scheduler->generateSchedule(
            $booth,
            $owner,
            $validated['start_date'],
            (int) $validated['days'],
            $validated['open_time'],
            (int) $validated['total_hours_per_day'],
            (int) $validated['shift_count'],
            (int) $validated['overlap_minutes']
        );

        return back()->with('success', "{$created} jadwal shift untuk {$booth->code} ({$validated['days']} hari) berhasil dibuat otomatis.");
    }

    public function storeShift(Request $request): RedirectResponse
    {
        $owner = $request->user();

        $validated = $request->validate([
            'booth_id' => ['required', 'integer'],
            'user_id' => ['required', 'integer'],
            'shift_date' => ['required', 'date'],
            'shift_number' => ['required', 'integer', 'min:1', 'max:6'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $booth = Booth::where('owner_id', $owner->id)->findOrFail($validated['booth_id']);
        $cashier = User::where('created_by', $owner->id)
            ->where('is_active', true)
            ->whereHas('role', fn ($q) => $q->where('name', Role::CASHIER))
            ->whereHas('boothAssignments', fn ($q) => $q->where('booth_id', $booth->id))
            ->findOrFail($validated['user_id']);

        CashierShift::create([
            'owner_id' => $owner->id,
            'booth_id' => $booth->id,
            'user_id' => $cashier->id,
            'shift_date' => $validated['shift_date'],
            'shift_number' => (int) $validated['shift_number'],
            'start_time' => $validated['start_time'].':00',
            'end_time' => $validated['end_time'].':00',
            'status' => 'scheduled',
            'notes' => $validated['notes'] ?? null,
        ]);

        return back()->with('success', "Shift manual untuk {$cashier->name} di {$booth->code} berhasil ditambahkan.");
    }

    public function recordLeaveOrSwap(Request $request, CashierShift $shift): RedirectResponse
    {
        $owner = $request->user();
        abort_unless((int) $shift->owner_id === (int) $owner->id, 403);

        $validated = $request->validate([
            'leave_type' => ['required', 'in:planned,sudden,off'],
            'reason' => ['required', 'string', 'max:255'],
            'swap_with_user_id' => ['nullable', 'integer'],
        ]);

        $record = $this->scheduler->recordLeaveOrSwap($shift, $owner, $validated);

        return back()->with('success', "Izin/tukar shift tercatat. {$record->booth_stability_note}");
    }

    public function destroyShift(Request $request, CashierShift $shift): RedirectResponse
    {
        abort_unless((int) $shift->owner_id === (int) $request->user()->id, 403);
        $shift->delete();

        return back()->with('success', 'Jadwal shift berhasil dihapus.');
    }
}
