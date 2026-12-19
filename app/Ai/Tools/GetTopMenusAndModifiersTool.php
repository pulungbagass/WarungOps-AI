<?php

namespace App\Ai\Tools;

use App\Ai\Tools\Concerns\ResolvesCopilotScope;
use App\Models\TransactionItem;
use App\Models\TransactionItemModifier;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetTopMenusAndModifiersTool implements Tool
{
    use ResolvesCopilotScope;

    public function description(): Stringable|string
    {
        return 'Mengambil menu terlaris, menu bermargin tertinggi, dan modifier Add-On (+) / Less-On (−) paling sering dipakai pada periode & booth tertentu.';
    }

    public function schema(JsonSchema $schema): array
    {
        return $this->periodSchemaFields($schema);
    }

    public function handle(Request $request): Stringable|string
    {
        $range = $this->resolvePeriod($this->arg($request, 'period'), $this->arg($request, 'date'));
        $booths = $this->resolveBooths(
            $this->arg($request, 'booth_id') ? (int) $this->arg($request, 'booth_id') : null,
            $this->arg($request, 'booth_name')
        );
        if ($booths['error']) {
            return $this->json(['error' => $booths['error']]);
        }
        if (empty($booths['ids'])) {
            return $this->json(['error' => 'Owner belum memiliki booth.']);
        }

        $from = $range['from']->toDateString();
        $to = $range['to']->toDateString();

        $base = fn () => TransactionItem::query()
            ->join('transactions', 'transactions.id', '=', 'transaction_items.transaction_id')
            ->whereIn('transactions.booth_id', $booths['ids'])
            ->where('transactions.payment_status', 'paid')
            ->whereBetween(DB::raw('DATE(transactions.created_at)'), [$from, $to])
            ->groupBy('transaction_items.menu_name_snapshot')
            ->selectRaw('transaction_items.menu_name_snapshot AS menu, SUM(transaction_items.quantity) AS qty, SUM(transaction_items.subtotal) AS omzet, SUM((transaction_items.final_unit_price - transaction_items.final_unit_hpp) * transaction_items.quantity) AS margin_kotor');

        $map = fn ($r): array => [
            'menu' => $r->menu,
            'terjual' => (int) $r->qty,
            'omzet' => round((float) $r->omzet, 2),
            'margin_kotor' => round((float) $r->margin_kotor, 2),
        ];

        $topQty = $base()->orderByDesc('qty')->limit(5)->get()->map($map)->all();
        $topMargin = $base()->orderByDesc('margin_kotor')->limit(5)->get()->map($map)->all();

        $modifiers = TransactionItemModifier::query()
            ->join('transaction_items', 'transaction_items.id', '=', 'transaction_item_modifiers.transaction_item_id')
            ->join('transactions', 'transactions.id', '=', 'transaction_items.transaction_id')
            ->join('ingredients', 'ingredients.id', '=', 'transaction_item_modifiers.ingredient_id')
            ->whereIn('transactions.booth_id', $booths['ids'])
            ->whereIn('transactions.payment_status', ['paid', 'hold_unpaid'])
            ->whereBetween(DB::raw('DATE(transactions.created_at)'), [$from, $to])
            ->groupBy('ingredients.name', 'transaction_item_modifiers.modifier_type')
            ->selectRaw('ingredients.name AS bahan, transaction_item_modifiers.modifier_type AS tipe, COUNT(*) AS jumlah_pakai, SUM(transaction_item_modifiers.price_delta * transaction_items.quantity) AS pendapatan_tambahan')
            ->orderByDesc('jumlah_pakai')
            ->limit(8)
            ->get()
            ->map(fn ($r): array => [
                'bahan' => $r->bahan,
                'tipe' => $r->tipe === 'add_on' ? 'Add-On (+)' : 'Less-On (−)',
                'jumlah_pakai' => (int) $r->jumlah_pakai,
                'pendapatan_tambahan' => round((float) $r->pendapatan_tambahan, 2),
            ])->all();

        return $this->json([
            'periode' => $range['label'],
            'cakupan' => $booths['label'],
            'menu_terlaris' => $topQty,
            'menu_margin_tertinggi' => $topMargin,
            'modifier_teratas' => $modifiers,
        ]);
    }
}
