<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\Booth\BoothExpenseController;
use App\Http\Controllers\Booth\BoothInventoryController;
use App\Http\Controllers\Booth\BoothSelectorController;
use App\Http\Controllers\Booth\PosController;
use App\Http\Controllers\Cashier\DashboardController as CashierDashboardController;
use App\Http\Controllers\Owner\BoothStaffController;
use App\Http\Controllers\Owner\CalendarController;
use App\Http\Controllers\Owner\CopilotController;
use App\Http\Controllers\Owner\DashboardController as OwnerDashboardController;
use App\Http\Controllers\Owner\MenuController as OwnerMenuController;
use App\Http\Controllers\Owner\OperationalNoteController;
use App\Http\Controllers\Owner\ParLevelController;
use App\Http\Controllers\Owner\ReportController;
use App\Http\Controllers\Owner\WarehouseController;
use App\Http\Controllers\SemanticSearchController;
use Illuminate\Support\Facades\Route;

Route::get('/', [AuthController::class, 'home'])->name('home');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('login.post');

    // Public registration strictly for Owner accounts
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'registerOwner'])->middleware('throttle:10,1')->name('register.post');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Unified Global Semantic Search (Cmd+K / /)
    Route::get('/search/semantic', [SemanticSearchController::class, 'search'])->name('search.semantic');

    // =========================================================================
    // OWNER AREA
    // =========================================================================
    Route::prefix('owner')->name('owner.')->middleware('role:owner')->group(function (): void {
        Route::get('/dashboard', [OwnerDashboardController::class, 'index'])->name('dashboard');
        Route::post('/ai-briefing/generate', [OwnerDashboardController::class, 'generateBriefing'])->middleware('throttle:10,1')->name('ai.briefing');
        Route::post('/booths/{booth}/ai-par-recommend', [OwnerDashboardController::class, 'recommendParLevels'])->middleware('throttle:10,1')->name('ai.par.recommend');
        Route::post('/ai-copilot/chat', [CopilotController::class, 'chat'])->middleware('throttle:10,1')->name('ai.copilot.chat');
        Route::get('/par-levels', [ParLevelController::class, 'index'])->name('par_levels.index');
        Route::post('/booth-stocks/{boothStock}/apply-par', [OwnerDashboardController::class, 'applyParLevel'])->name('ai.par.apply');
        Route::post('/booths/{booth}/apply-all-par', [OwnerDashboardController::class, 'applyAllParLevels'])->name('ai.par.apply_all');

        // Laporan Eksekutif (PDF & Excel)
        Route::middleware('throttle:20,1')->group(function (): void {
            Route::get('/reports/export/pdf', [ReportController::class, 'pdf'])->name('reports.pdf');
            Route::get('/reports/export/excel', [ReportController::class, 'excel'])->name('reports.excel');
        });

        // Central Warehouse & Multi-Unit
        Route::get('/warehouse', [WarehouseController::class, 'index'])->name('warehouse.index');
        Route::get('/warehouse/movements', [WarehouseController::class, 'movements'])->name('warehouse.movements');
        Route::post('/warehouse/ingredients', [WarehouseController::class, 'storeIngredient'])->name('warehouse.ingredients.store');
        Route::put('/warehouse/ingredients/{ingredient}', [WarehouseController::class, 'updateIngredient'])->name('warehouse.ingredients.update');
        Route::post('/warehouse/ingredients/{ingredient}/purchase-in', [WarehouseController::class, 'purchaseIn'])->name('warehouse.ingredients.purchase');
        Route::post('/warehouse/ingredients/{ingredient}/adjust', [WarehouseController::class, 'adjustStock'])->name('warehouse.ingredients.adjust');
        Route::post('/warehouse/ingredients/{ingredient}/conversions', [WarehouseController::class, 'storeCustomConversion'])->name('warehouse.ingredients.conversions');

        // Menu & BOM Recipe Builder
        Route::get('/menus', [OwnerMenuController::class, 'index'])->name('menus.index');
        Route::post('/menus/categories', [OwnerMenuController::class, 'storeCategory'])->name('menus.categories.store');
        Route::post('/menus', [OwnerMenuController::class, 'store'])->name('menus.store');
        Route::put('/menus/{menu}', [OwnerMenuController::class, 'update'])->name('menus.update');
        Route::delete('/menus/{menu}', [OwnerMenuController::class, 'destroy'])->name('menus.destroy');

        // Booth & Cashier Management
        Route::get('/booths-staff', [BoothStaffController::class, 'index'])->name('booths.index');
        Route::post('/booths', [BoothStaffController::class, 'storeBooth'])->name('booths.store');
        Route::put('/booths/{booth}', [BoothStaffController::class, 'updateBooth'])->name('booths.update');
        Route::post('/cashiers', [BoothStaffController::class, 'storeCashier'])->name('cashiers.store');
        Route::put('/cashiers/{cashier}', [BoothStaffController::class, 'updateCashier'])->name('cashiers.update');
        Route::get('/cashiers/{cashier}/pin', [BoothStaffController::class, 'revealPin'])->middleware('throttle:40,1')->name('cashiers.pin');

        // Operational Calendar & Cashier Shift Scheduling (Owner Only)
        Route::get('/calendar', [CalendarController::class, 'index'])->name('calendar.index');
        Route::get('/calendar/{date}', [CalendarController::class, 'showDate'])->where('date', '\d{4}-\d{2}-\d{2}')->name('calendar.show');
        Route::post('/calendar/shifts/generate', [CalendarController::class, 'generateShifts'])->name('shifts.generate');
        Route::post('/calendar/shifts', [CalendarController::class, 'storeShift'])->name('shifts.store');
        Route::post('/calendar/shifts/{shift}/leave-swap', [CalendarController::class, 'recordLeaveOrSwap'])->name('shifts.leave_swap');
        Route::delete('/calendar/shifts/{shift}', [CalendarController::class, 'destroyShift'])->name('shifts.destroy');

        // Operational Notes (Semantic Vector Indexed & Optional Alarm Reminders)
        Route::get('/notes', [OperationalNoteController::class, 'index'])->name('notes.index');
        Route::post('/notes', [OperationalNoteController::class, 'store'])->name('notes.store');
        Route::put('/notes/{note}', [OperationalNoteController::class, 'update'])->name('notes.update');
        Route::post('/notes/{note}/toggle', [OperationalNoteController::class, 'toggleResolve'])->name('notes.toggle');
        Route::delete('/notes/{note}', [OperationalNoteController::class, 'destroy'])->name('notes.destroy');

        Route::get('/operational-notes/due-alarms', [OperationalNoteController::class, 'dueAlarms'])->name('notes.due_alarms');
        Route::post('/operational-notes/{note}/snooze', [OperationalNoteController::class, 'snooze'])->name('notes.snooze');
        Route::post('/operational-notes/{note}/acknowledge', [OperationalNoteController::class, 'acknowledge'])->name('notes.acknowledge');
    });

    // =========================================================================
    // CASHIER DASHBOARD
    // =========================================================================
    Route::prefix('cashier')->name('cashier.')->middleware('role:cashier')->group(function (): void {
        Route::get('/dashboard', [CashierDashboardController::class, 'index'])->name('dashboard');
    });

    // =========================================================================
    // BOOTH SELECTOR & CASHIER / FIELD WORKSPACE
    // =========================================================================
    Route::middleware('role:owner,cashier')->group(function (): void {
        Route::get('/booths', [BoothSelectorController::class, 'index'])->name('booth.selector');

        Route::prefix('/booths/{booth}')->name('booth.')->middleware('booth.access')->group(function (): void {
            // POS Terminal
            Route::get('/pos', [PosController::class, 'index'])->name('pos');
            Route::post('/pos/switch-pin', [PosController::class, 'switchPin'])->middleware('throttle:10,1')->name('pos.switch_pin');
            Route::post('/pos/checkout', [PosController::class, 'checkout'])->name('pos.checkout');
            Route::post('/pos/transactions/{transaction}/settle', [PosController::class, 'settleHold'])->name('pos.settle');
            Route::post('/pos/transactions/{transaction}/void', [PosController::class, 'voidTransaction'])->name('pos.void');
            Route::post('/pos/transactions/{transaction}/print', [PosController::class, 'printBill'])->name('pos.print');
            Route::get('/pos/transactions/{transaction}/receipt', [PosController::class, 'receipt'])->name('pos.receipt');

            // Persistent Booth Inventory & Ready-Batch Prep
            Route::get('/inventory', [BoothInventoryController::class, 'index'])->name('inventory');
            Route::post('/inventory/auto-restock', [BoothInventoryController::class, 'autoRestock'])->name('inventory.auto_restock');
            Route::post('/inventory/manual-restock', [BoothInventoryController::class, 'manualRestock'])->name('inventory.manual_restock');
            Route::post('/inventory/return-stock', [BoothInventoryController::class, 'returnStock'])->name('inventory.return_stock');
            Route::post('/inventory/prep-batch', [BoothInventoryController::class, 'prepReadyBatch'])->name('inventory.prep_batch');
            Route::post('/inventory/opname', [BoothInventoryController::class, 'recordOpname'])->name('inventory.opname');
            Route::put('/inventory/stocks/{boothStock}/par', [BoothInventoryController::class, 'updateParLevel'])->name('inventory.update_par');

            // Back-Office Booth Expenses & Weekly Recap
            Route::get('/expenses', [BoothExpenseController::class, 'index'])->name('expenses');
            Route::post('/expenses', [BoothExpenseController::class, 'store'])->name('expenses.store');
        });
    });
});
