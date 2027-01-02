<?php

namespace App\Services;

use App\Models\Booth;
use App\Models\BoothReadyMenu;
use App\Models\BoothStock;
use App\Models\Ingredient;
use App\Models\Menu;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Models\TransactionItemModifier;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class PosCheckoutService
{
    public function __construct(
        protected UnitConversionService $unitConversion,
        protected RecapService $recapService
    ) {}

    /**
     * Execute POS checkout (either 'paid' or 'hold_unpaid').
     * Deducts booth inventory immediately because food/drink is prepared on order.
     */
    public function createOrder(Booth $booth, User $cashier, array $payload): Transaction
    {
        $itemsPayload = $payload['items'] ?? [];
        if (empty($itemsPayload)) {
            throw new RuntimeException('Keranjang pesanan masih kosong.');
        }

        $paymentStatus = $payload['payment_status'] ?? 'paid';
        if (! in_array($paymentStatus, ['paid', 'hold_unpaid'], true)) {
            throw new RuntimeException('Status pembayaran tidak valid.');
        }

        $orderType = $payload['order_type'] ?? 'takeaway';
        $paymentMethod = $paymentStatus === 'paid' ? ($payload['payment_method'] ?? 'cash') : null;
        $discountAmount = max(0.0, round((float) ($payload['discount_amount'] ?? 0), 2));

        $transaction = DB::transaction(function () use (
            $booth,
            $cashier,
            $payload,
            $itemsPayload,
            $paymentStatus,
            $orderType,
            $paymentMethod,
            $discountAmount
        ): Transaction {
            $invoiceNumber = 'TRX-'.strtoupper($booth->code).'-'.now()->format('Ymd-His').'-'.strtoupper(Str::random(4));

            $trx = Transaction::create([
                'invoice_number' => $invoiceNumber,
                'booth_id' => $booth->id,
                'cashier_id' => $cashier->id,
                'customer_name' => $payload['customer_name'] ?? null,
                'table_or_queue_no' => $payload['table_or_queue_no'] ?? null,
                'order_type' => $orderType,
                'payment_status' => $paymentStatus,
                'payment_method' => $paymentMethod,
                'subtotal' => 0,
                'discount_amount' => $discountAmount,
                'grand_total' => 0,
                'total_hpp' => 0,
                'amount_paid' => 0,
                'change_amount' => 0,
                // Hold Bill tidak mencetak apa pun; cetak bill dilakukan dari menu Tagihan (increment saat dicetak).
                'bill_printed_count' => 0,
                'paid_at' => $paymentStatus === 'paid' ? now() : null,
            ]);

            $ingredientDeductions = [];
            $readyBatchDeductions = [];
            $trxSubtotal = 0.0;
            $trxTotalHpp = 0.0;

            foreach ($itemsPayload as $itemInput) {
                $qty = max(1, (int) ($itemInput['quantity'] ?? 1));
                /** @var Menu $menu */
                $menu = Menu::with(['recipes.ingredient.baseUnit', 'recipes.ingredient.displayUnit'])
                    ->where('owner_id', $booth->owner_id)
                    ->findOrFail($itemInput['menu_id']);

                $recipeMap = $menu->recipes->keyBy('ingredient_id');
                $baseUnitPrice = (float) $menu->selling_price;
                $baseUnitHpp = (float) $menu->calculated_hpp;

                // Queue base inventory deductions
                if ($menu->fulfillment_type === 'ready_batch') {
                    $readyBatchDeductions[$menu->id] = ($readyBatchDeductions[$menu->id] ?? 0) + $qty;
                } else {
                    foreach ($menu->recipes as $recipe) {
                        $ingId = (int) $recipe->ingredient_id;
                        $ingredientDeductions[$ingId] = ($ingredientDeductions[$ingId] ?? 0.0)
                            + ((float) $recipe->quantity_base * $qty);
                    }
                }

                $modifiersTotalPrice = 0.0;
                $modifiersTotalHpp = 0.0;
                $preparedModifiers = [];

                foreach (($itemInput['modifiers'] ?? []) as $modInput) {
                    $modType = $modInput['modifier_type'] ?? 'add_on';
                    if (! in_array($modType, ['add_on', 'less_on'], true)) {
                        continue;
                    }

                    /** @var Ingredient $ingredient */
                    $ingredient = Ingredient::with(['baseUnit', 'displayUnit'])
                        ->where('owner_id', $booth->owner_id)
                        ->findOrFail($modInput['ingredient_id']);
                    $inputUnitId = (int) ($modInput['input_unit_id'] ?? $ingredient->base_unit_id);
                    $inputUnit = Unit::findOrFail($inputUnitId);
                    $inputQty = max(0.0001, (float) ($modInput['input_quantity'] ?? 1));
                    $qtyBase = $this->unitConversion->toBase($ingredient, $inputQty, $inputUnit);

                    if ($modType === 'add_on') {
                        $priceDelta = isset($modInput['price_delta']) && $modInput['price_delta'] !== ''
                            ? round((float) $modInput['price_delta'], 2)
                            : round((float) $ingredient->default_addon_price * $inputQty, 2);
                        $hppDelta = round($qtyBase * (float) $ingredient->avg_cost_per_base_unit, 2);
                        $qtyBaseDelta = $qtyBase;

                        $ingredientDeductions[$ingredient->id] = ($ingredientDeductions[$ingredient->id] ?? 0.0)
                            + ($qtyBase * $qty);
                    } else {
                        // less_on (-)
                        $recipeItem = $recipeMap->get($ingredient->id);
                        if ($recipeItem && ! $recipeItem->is_removable) {
                            throw new RuntimeException("Bahan \"{$ingredient->name}\" wajib pada menu \"{$menu->name}\" dan tidak dapat di-Less-On.");
                        }

                        if ($recipeItem) {
                            $qtyBase = min($qtyBase, (float) $recipeItem->quantity_base);
                        }

                        $priceDelta = 0.00;
                        $hppDelta = -round($qtyBase * (float) $ingredient->avg_cost_per_base_unit, 2);
                        $qtyBaseDelta = -$qtyBase;

                        if ($menu->fulfillment_type !== 'ready_batch') {
                            $ingredientDeductions[$ingredient->id] = ($ingredientDeductions[$ingredient->id] ?? 0.0)
                                - ($qtyBase * $qty);
                        }
                    }

                    $modifiersTotalPrice += $priceDelta;
                    $modifiersTotalHpp += $hppDelta;

                    $preparedModifiers[] = [
                        'ingredient_id' => $ingredient->id,
                        'modifier_type' => $modType,
                        'input_unit_id' => $inputUnit->id,
                        'input_quantity' => round($inputQty, 4),
                        'quantity_base_delta' => round($qtyBaseDelta, 4),
                        'price_delta' => round($priceDelta, 2),
                        'hpp_delta' => round($hppDelta, 2),
                    ];
                }

                $finalUnitPrice = max(0.0, round($baseUnitPrice + $modifiersTotalPrice, 2));
                $finalUnitHpp = max(0.0, round($baseUnitHpp + $modifiersTotalHpp, 2));
                $itemSubtotal = round($finalUnitPrice * $qty, 2);

                $trxItem = TransactionItem::create([
                    'transaction_id' => $trx->id,
                    'menu_id' => $menu->id,
                    'menu_name_snapshot' => $menu->name,
                    'quantity' => $qty,
                    'base_unit_price' => round($baseUnitPrice, 2),
                    'modifiers_total_price' => round($modifiersTotalPrice, 2),
                    'final_unit_price' => $finalUnitPrice,
                    'final_unit_hpp' => $finalUnitHpp,
                    'subtotal' => $itemSubtotal,
                    'notes' => $itemInput['notes'] ?? null,
                    'created_at' => now(),
                ]);

                foreach ($preparedModifiers as $modRow) {
                    TransactionItemModifier::create(array_merge($modRow, [
                        'transaction_item_id' => $trxItem->id,
                        'created_at' => now(),
                    ]));
                }

                $trxSubtotal += $itemSubtotal;
                $trxTotalHpp += ($finalUnitHpp * $qty);
            }

            // Deterministically deduct ready-batch portions with row locks
            foreach ($readyBatchDeductions as $menuId => $portionsNeeded) {
                $readyMenu = BoothReadyMenu::where('booth_id', $booth->id)
                    ->where('menu_id', $menuId)
                    ->lockForUpdate()
                    ->first();

                $availablePortions = (int) ($readyMenu?->ready_portions ?? 0);
                if ($availablePortions < $portionsNeeded) {
                    $menuName = Menu::find($menuId)?->name ?? "#{$menuId}";
                    throw new RuntimeException(
                        "Porsi siap saji \"{$menuName}\" di booth hanya tersisa {$availablePortions} porsi (butuh {$portionsNeeded}). Silakan masak/prep batch dahulu."
                    );
                }

                $readyMenu->update([
                    'ready_portions' => $availablePortions - $portionsNeeded,
                ]);
            }

            // Deterministically deduct raw/retail booth stocks with row locks
            foreach ($ingredientDeductions as $ingredientId => $deltaNeeded) {
                $netNeeded = round((float) $deltaNeeded, 4);
                if ($netNeeded <= 0.0001) {
                    continue;
                }

                $boothStock = BoothStock::where('booth_id', $booth->id)
                    ->where('ingredient_id', $ingredientId)
                    ->lockForUpdate()
                    ->first();

                $current = (float) ($boothStock?->current_stock_base ?? 0);
                if ($current + 0.0001 < $netNeeded) {
                    /** @var Ingredient $ing */
                    $ing = Ingredient::with(['baseUnit', 'displayUnit'])->findOrFail($ingredientId);
                    throw new RuntimeException(
                        "Stok booth \"{$ing->name}\" tidak mencukupi. Sisa: "
                        .$this->unitConversion->formatDisplay($ing, $current)
                        .', Butuh: '.$this->unitConversion->formatDisplay($ing, $netNeeded)
                        .'. Silakan lakukan Auto-Restock terlebih dahulu.'
                    );
                }

                $boothStock->update([
                    'current_stock_base' => round(max(0.0, $current - $netNeeded), 4),
                ]);
            }

            $grandTotal = max(0.0, round($trxSubtotal - $discountAmount, 2));
            $amountPaid = $paymentStatus === 'paid'
                ? round((float) ($payload['amount_paid'] ?? $grandTotal), 2)
                : 0.0;

            if ($paymentStatus === 'paid' && $paymentMethod === 'cash' && $amountPaid + 0.01 < $grandTotal) {
                throw new RuntimeException('Nominal bayar tunai kurang dari total tagihan.');
            }

            if ($paymentStatus === 'paid' && $paymentMethod !== 'cash' && $amountPaid <= 0) {
                $amountPaid = $grandTotal;
            }

            $changeAmount = $paymentStatus === 'paid' ? max(0.0, round($amountPaid - $grandTotal, 2)) : 0.0;

            $trx->update([
                'subtotal' => round($trxSubtotal, 2),
                'grand_total' => $grandTotal,
                'total_hpp' => round($trxTotalHpp, 2),
                'amount_paid' => $amountPaid,
                'change_amount' => $changeAmount,
            ]);

            return $trx->fresh(['items.modifiers.ingredient', 'items.modifiers.inputUnit', 'booth', 'cashier']);
        });

        $this->recapService->syncDailyRecap($booth, $transaction->created_at->toDateString());

        return $transaction;
    }

    /**
     * Settle a held bill (hold_unpaid -> paid). Stock was already deducted when created.
     */
    public function settleHeldBill(Transaction $transaction, string $paymentMethod, float $amountPaid): Transaction
    {
        if (! in_array($paymentMethod, ['cash', 'qris', 'transfer'], true)) {
            throw new RuntimeException('Metode pembayaran tidak valid.');
        }

        $settled = DB::transaction(function () use ($transaction, $paymentMethod, $amountPaid): Transaction {
            /** @var Transaction $locked */
            $locked = Transaction::whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            if ($locked->payment_status !== 'hold_unpaid') {
                throw new RuntimeException('Transaksi ini bukan tagihan tertahan (Hold Bill).');
            }

            $grandTotal = (float) $locked->grand_total;
            $paid = $paymentMethod === 'cash' ? round($amountPaid, 2) : ($amountPaid > 0 ? round($amountPaid, 2) : $grandTotal);

            if ($paymentMethod === 'cash' && $paid + 0.01 < $grandTotal) {
                throw new RuntimeException('Nominal pembayaran tunai kurang dari grand total.');
            }

            $locked->update([
                'payment_status' => 'paid',
                'payment_method' => $paymentMethod,
                'amount_paid' => $paid,
                'change_amount' => max(0.0, round($paid - $grandTotal, 2)),
                'paid_at' => now(),
            ]);

            return $locked->fresh(['booth', 'items.modifiers']);
        });

        $this->recapService->syncDailyRecap($settled->booth, $settled->created_at->toDateString());

        return $settled;
    }

    /**
     * Void a transaction (paid or hold_unpaid) and restore deducted booth stock.
     */
    public function voidTransaction(Transaction $transaction): Transaction
    {
        $voided = DB::transaction(function () use ($transaction): Transaction {
            /** @var Transaction $locked */
            $locked = Transaction::with(['items.menu.recipes', 'items.modifiers', 'booth'])
                ->whereKey($transaction->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->payment_status === 'voided') {
                throw new RuntimeException('Transaksi ini sudah berstatus void.');
            }

            $ingredientRestores = [];
            $readyBatchRestores = [];

            foreach ($locked->items as $item) {
                $qty = (int) $item->quantity;
                $menu = $item->menu;

                if ($menu && $menu->fulfillment_type === 'ready_batch') {
                    $readyBatchRestores[$menu->id] = ($readyBatchRestores[$menu->id] ?? 0) + $qty;
                } elseif ($menu) {
                    foreach ($menu->recipes as $recipe) {
                        $ingId = (int) $recipe->ingredient_id;
                        $ingredientRestores[$ingId] = ($ingredientRestores[$ingId] ?? 0.0)
                            + ((float) $recipe->quantity_base * $qty);
                    }
                }

                foreach ($item->modifiers as $mod) {
                    // quantity_base_delta is + for add_on and - for less_on
                    if ($mod->modifier_type === 'less_on' && $menu && $menu->fulfillment_type === 'ready_batch') {
                        continue;
                    }
                    $ingId = (int) $mod->ingredient_id;
                    $ingredientRestores[$ingId] = ($ingredientRestores[$ingId] ?? 0.0)
                        + ((float) $mod->quantity_base_delta * $qty);
                }
            }

            foreach ($readyBatchRestores as $menuId => $portions) {
                $readyMenu = BoothReadyMenu::where('booth_id', $locked->booth_id)
                    ->where('menu_id', $menuId)
                    ->lockForUpdate()
                    ->first();

                if ($readyMenu) {
                    $readyMenu->update([
                        'ready_portions' => $readyMenu->ready_portions + $portions,
                    ]);
                }
            }

            foreach ($ingredientRestores as $ingredientId => $qtyToRestore) {
                $restore = round((float) $qtyToRestore, 4);
                if ($restore <= 0.0001) {
                    continue;
                }

                $boothStock = BoothStock::where('booth_id', $locked->booth_id)
                    ->where('ingredient_id', $ingredientId)
                    ->lockForUpdate()
                    ->first();

                if ($boothStock) {
                    $boothStock->update([
                        'current_stock_base' => round((float) $boothStock->current_stock_base + $restore, 4),
                    ]);
                }
            }

            $locked->update([
                'payment_status' => 'voided',
            ]);

            return $locked->fresh(['booth']);
        });

        $this->recapService->syncDailyRecap($voided->booth, $voided->created_at->toDateString());

        return $voided;
    }

    public function incrementBillPrintCount(Transaction $transaction): Transaction
    {
        $transaction->increment('bill_printed_count');

        return $transaction->fresh();
    }
}
