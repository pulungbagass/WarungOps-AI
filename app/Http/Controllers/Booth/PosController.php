<?php

namespace App\Http\Controllers\Booth;

use App\Http\Controllers\Controller;
use App\Models\Booth;
use App\Models\BoothReadyMenu;
use App\Models\BoothStock;
use App\Models\Ingredient;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\Transaction;
use App\Models\Unit;
use App\Models\User;
use App\Services\PosCheckoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class PosController extends Controller
{
    public function __construct(
        protected PosCheckoutService $posService
    ) {}

    public function index(Request $request, Booth $booth): View
    {
        $user = $request->user();
        $ownerId = (int) $booth->owner_id;
        $boothPermissions = $request->attributes->get('booth_permissions', [
            'can_restock' => true,
            'can_record_expense' => true,
        ]);

        $categories = MenuCategory::where('owner_id', $ownerId)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $readyMap = BoothReadyMenu::where('booth_id', $booth->id)
            ->pluck('ready_portions', 'menu_id');

        $boothStockMap = BoothStock::where('booth_id', $booth->id)
            ->pluck('current_stock_base', 'ingredient_id');

        $menus = Menu::with(['category', 'recipes.ingredient.baseUnit', 'recipes.inputUnit'])
            ->where('owner_id', $ownerId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(function (Menu $menu) use ($readyMap, $boothStockMap): array {
                $isReadyBatch = $menu->fulfillment_type === 'ready_batch';
                $readyPortions = $isReadyBatch ? (int) ($readyMap->get($menu->id, 0)) : null;

                // Estimate max portions available from booth raw stock
                $maxFromRaw = null;
                if (! $isReadyBatch && $menu->recipes->isNotEmpty()) {
                    $limits = [];
                    foreach ($menu->recipes as $r) {
                        $avail = (float) ($boothStockMap->get($r->ingredient_id, 0));
                        $need = (float) $r->quantity_base;
                        $limits[] = $need > 0 ? (int) floor($avail / $need) : 999;
                    }
                    $maxFromRaw = empty($limits) ? 0 : min($limits);
                }

                return [
                    'id' => $menu->id,
                    'sku' => $menu->sku,
                    'name' => $menu->name,
                    'category_id' => $menu->category_id,
                    'category_name' => $menu->category?->name ?? 'Umum',
                    'fulfillment_type' => $menu->fulfillment_type,
                    'selling_price' => (float) $menu->selling_price,
                    'calculated_hpp' => (float) $menu->calculated_hpp,
                    'ready_portions' => $readyPortions,
                    'available_portions' => $isReadyBatch ? $readyPortions : $maxFromRaw,
                    'removable_ingredients' => $menu->recipes
                        ->where('is_removable', true)
                        ->values()
                        ->map(fn ($r): array => [
                            'ingredient_id' => $r->ingredient_id,
                            'name' => $r->ingredient->name,
                            'input_unit_id' => $r->input_unit_id,
                            'unit_symbol' => $r->inputUnit?->symbol ?? $r->ingredient->baseUnit?->symbol ?? '',
                            'input_quantity' => (float) $r->input_quantity,
                            'quantity_base' => (float) $r->quantity_base,
                        ])->all(),
                ];
            })->values();

        // Add-On candidates (addon_item & raw_material & retail_goods that have addon price or usable)
        $addonIngredients = Ingredient::with(['baseUnit', 'displayUnit', 'unitConversions.fromUnit'])
            ->where('owner_id', $ownerId)
            ->orderBy('name')
            ->get()
            ->map(function (Ingredient $ing) use ($boothStockMap): array {
                return [
                    'id' => $ing->id,
                    'name' => $ing->name,
                    'item_type' => $ing->item_type,
                    'base_unit_id' => $ing->base_unit_id,
                    'base_unit_symbol' => $ing->baseUnit?->symbol ?? '',
                    'default_addon_price' => (float) $ing->default_addon_price,
                    'booth_stock_base' => (float) ($boothStockMap->get($ing->id, 0)),
                ];
            })->values();

        $units = Unit::orderBy('category')->orderBy('base_multiplier')->get();

        $heldBills = Transaction::with(['items.modifiers.ingredient', 'items.modifiers.inputUnit', 'cashier'])
            ->where('booth_id', $booth->id)
            ->where('payment_status', 'hold_unpaid')
            ->latest()
            ->get();

        $recentTransactions = Transaction::with(['items', 'cashier'])
            ->where('booth_id', $booth->id)
            ->whereDate('created_at', now()->toDateString())
            ->latest()
            ->limit(15)
            ->get();

        // Cashiers assigned to this booth for PIN switch display
        $boothOperators = User::where('is_active', true)
            ->where(function ($q) use ($ownerId, $booth): void {
                $q->where('id', $ownerId)
                    ->orWhereHas('boothAssignments', fn ($sub) => $sub->where('booth_id', $booth->id));
            })
            ->get(['id', 'name', 'role_id']);

        return view('booth.pos', compact(
            'booth',
            'user',
            'boothPermissions',
            'categories',
            'menus',
            'addonIngredients',
            'units',
            'heldBills',
            'recentTransactions',
            'boothOperators'
        ));
    }

    public function switchPin(Request $request, Booth $booth): JsonResponse
    {
        $validated = $request->validate([
            'pin_code' => ['required', 'digits:6'],
        ], [
            'pin_code.digits' => 'PIN wajib 6 digit angka.',
        ]);

        $ownerId = (int) $booth->owner_id;

        // PIN diverifikasi dengan Hash::check, hanya terhadap owner booth ini & kasir yang
        // ditugaskan ke booth ini — sehingga PIN yang sama di booth/owner lain tidak bentrok.
        $candidates = User::where('is_active', true)
            ->whereNotNull('pin_code')
            ->where(function ($q) use ($ownerId, $booth): void {
                $q->where('id', $ownerId)
                    ->orWhereHas('boothAssignments', fn ($sub) => $sub->where('booth_id', $booth->id));
            })
            ->get();

        $targetUser = $candidates->first(
            fn (User $candidate): bool => $candidate->verifyPin($validated['pin_code'])
        );

        if (! $targetUser) {
            return response()->json([
                'message' => 'PIN kasir tidak ditemukan atau tidak memiliki akses ke booth ini.',
            ], 422);
        }

        Auth::login($targetUser);
        $request->session()->regenerate();
        $targetUser->update(['last_login_at' => now()]);

        return response()->json([
            'message' => "Berhasil ganti kasir ke {$targetUser->name}.",
            'user' => [
                'id' => $targetUser->id,
                'name' => $targetUser->name,
                'role' => $targetUser->role?->name,
            ],
        ]);
    }

    public function checkout(Request $request, Booth $booth): JsonResponse
    {
        $validated = $request->validate([
            'order_type' => ['required', 'in:dine_in,takeaway,online_ojol'],
            'payment_status' => ['required', 'in:paid,hold_unpaid'],
            'payment_method' => ['nullable', 'in:cash,qris,transfer'],
            'customer_name' => ['nullable', 'string', 'max:100'],
            'table_or_queue_no' => ['nullable', 'string', 'max:30'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'amount_paid' => ['nullable', 'numeric', 'min:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.menu_id' => ['required', Rule::exists('menus', 'id')->where('owner_id', $booth->owner_id)],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
            'items.*.modifiers' => ['nullable', 'array'],
            'items.*.modifiers.*.ingredient_id' => ['required', Rule::exists('ingredients', 'id')->where('owner_id', $booth->owner_id)],
            'items.*.modifiers.*.modifier_type' => ['required', 'in:add_on,less_on'],
            'items.*.modifiers.*.input_unit_id' => ['required', 'exists:units,id'],
            'items.*.modifiers.*.input_quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.modifiers.*.price_delta' => ['nullable', 'numeric', 'min:0'],
        ]);

        try {
            $trx = $this->posService->createOrder($booth, $request->user(), $validated);

            return response()->json([
                'message' => $trx->payment_status === 'hold_unpaid'
                    ? "Pesanan {$trx->invoice_number} disimpan ke Tagihan Tertahan (Hold Bill)."
                    : "Pembayaran {$trx->invoice_number} berhasil dicatat.",
                'transaction' => $trx,
                'receipt_url' => route('booth.pos.receipt', [$booth, $trx]),
            ]);
        } catch (Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function settleHold(Request $request, Booth $booth, Transaction $transaction): JsonResponse
    {
        abort_unless((int) $transaction->booth_id === (int) $booth->id, 404);

        $validated = $request->validate([
            'payment_method' => ['required', 'in:cash,qris,transfer'],
            'amount_paid' => ['required', 'numeric', 'min:0'],
        ]);

        try {
            $settled = $this->posService->settleHeldBill(
                $transaction,
                $validated['payment_method'],
                (float) $validated['amount_paid']
            );

            return response()->json([
                'message' => "Tagihan {$settled->invoice_number} berhasil dilunasi.",
                'transaction' => $settled,
                'receipt_url' => route('booth.pos.receipt', [$booth, $settled]),
            ]);
        } catch (Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function voidTransaction(Request $request, Booth $booth, Transaction $transaction): JsonResponse
    {
        abort_unless((int) $transaction->booth_id === (int) $booth->id, 404);

        try {
            $voided = $this->posService->voidTransaction($transaction);

            return response()->json([
                'message' => "Transaksi {$voided->invoice_number} dibatalkan (Void) & stok booth telah dikembalikan.",
                'transaction' => $voided,
            ]);
        } catch (Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function printBill(Request $request, Booth $booth, Transaction $transaction): JsonResponse
    {
        abort_unless((int) $transaction->booth_id === (int) $booth->id, 404);

        $updated = $this->posService->incrementBillPrintCount($transaction);

        return response()->json([
            'bill_printed_count' => $updated->bill_printed_count,
            'receipt_url' => route('booth.pos.receipt', [$booth, $updated]),
        ]);
    }

    public function receipt(Request $request, Booth $booth, Transaction $transaction): View
    {
        abort_unless((int) $transaction->booth_id === (int) $booth->id, 404);

        $transaction->load(['items.modifiers.ingredient', 'items.modifiers.inputUnit', 'cashier', 'booth']);

        return view('booth.receipt', compact('booth', 'transaction'));
    }
}
