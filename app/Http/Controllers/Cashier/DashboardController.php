<?php

namespace App\Http\Controllers\Cashier;

use App\Http\Controllers\Controller;
use App\Models\CashierShift;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $cashier = $request->user();
        $todayStr = now()->toDateString();
        $tomorrowStr = now()->addDay()->toDateString();
        $weekEndStr = now()->addDays(6)->toDateString();

        $assignedBooths = $cashier->assignedBooths()
            ->where('booths.is_active', true)
            ->orderBy('booths.code')
            ->get();

        $upcomingShifts = CashierShift::with('booth')
            ->where('user_id', $cashier->id)
            ->whereBetween('shift_date', [$todayStr, $weekEndStr])
            ->orderBy('shift_date')
            ->orderBy('start_time')
            ->get();

        $todayShifts = $upcomingShifts->filter(fn (CashierShift $s): bool => $s->shift_date->toDateString() === $todayStr)->values();
        $tomorrowShifts = $upcomingShifts->filter(fn (CashierShift $s): bool => $s->shift_date->toDateString() === $tomorrowStr)->values();

        $todayTransactionsCount = Transaction::where('cashier_id', $cashier->id)
            ->whereDate('created_at', $todayStr)
            ->where('payment_status', 'paid')
            ->count();

        $currentShiftLabel = $todayShifts->isNotEmpty()
            ? $todayShifts->map(fn (CashierShift $s): string => ($s->booth?->code ?? '').' '.$s->timeRangeLabel())->implode(' · ')
            : 'Tidak ada shift hari ini';

        return view('cashier.dashboard', compact(
            'cashier',
            'assignedBooths',
            'upcomingShifts',
            'todayShifts',
            'tomorrowShifts',
            'todayTransactionsCount',
            'currentShiftLabel'
        ));
    }
}
