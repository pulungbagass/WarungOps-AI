<?php

namespace App\Http\Controllers\Booth;

use App\Http\Controllers\Controller;
use App\Models\Booth;
use App\Models\BoothExpense;
use App\Services\RecapService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BoothExpenseController extends Controller
{
    public function __construct(
        protected RecapService $recapService
    ) {}

    public function index(Request $request, Booth $booth): View
    {
        $boothPermissions = $request->attributes->get('booth_permissions', [
            'can_restock' => true,
            'can_record_expense' => true,
        ]);

        $isoYearWeek = $request->query('week') ? (int) $request->query('week') : (int) now()->format('oW');
        $weeklyRecap = $this->recapService->getWeeklyRecap((int) $booth->owner_id, $booth->id, $isoYearWeek);

        $expenses = BoothExpense::with('recorder')
            ->where('booth_id', $booth->id)
            ->latest('expense_date')
            ->latest('id')
            ->limit(40)
            ->get();

        $categories = [
            'gas_fuel' => 'Gas LPG & Bahan Bakar',
            'packaging' => 'Kemasan / Gelas / Sedotan',
            'ice_water' => 'Es Batu & Air Galon',
            'emergency_ingredient' => 'Belanja Bahan Darurat',
            'retribution_other' => 'Kebersihan, Listrik & Lainnya',
        ];

        $isoYear = (int) substr((string) $isoYearWeek, 0, 4);
        $isoWeek = (int) substr((string) $isoYearWeek, 4, 2);
        $currentMonday = now()->setISODate($isoYear, $isoWeek, 1);
        $prevWeek = (int) $currentMonday->copy()->subWeek()->format('oW');
        $nextWeek = (int) $currentMonday->copy()->addWeek()->format('oW');

        return view('booth.expenses', compact(
            'booth',
            'boothPermissions',
            'expenses',
            'categories',
            'weeklyRecap',
            'prevWeek',
            'nextWeek'
        ));
    }

    public function store(Request $request, Booth $booth): RedirectResponse
    {
        $perms = $request->attributes->get('booth_permissions', []);
        abort_unless((bool) ($perms['can_record_expense'] ?? false), 403, 'Anda tidak memiliki izin mencatat pengeluaran booth.');

        $validated = $request->validate([
            'expense_date' => ['required', 'date'],
            'category' => ['required', 'in:gas_fuel,packaging,ice_water,emergency_ingredient,retribution_other'],
            'title' => ['required', 'string', 'max:150'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'receipt_note' => ['nullable', 'string'],
        ]);

        $expense = BoothExpense::create([
            'booth_id' => $booth->id,
            'recorded_by' => $request->user()->id,
            'expense_date' => $validated['expense_date'],
            'category' => $validated['category'],
            'title' => trim($validated['title']),
            'amount' => $validated['amount'],
            'receipt_note' => $validated['receipt_note'] ?? null,
        ]);

        $this->recapService->syncDailyRecap($booth, $expense->expense_date);

        return back()->with('success', 'Pengeluaran booth dicatat & rekap laba bersih harian otomatis diperbarui.');
    }
}
