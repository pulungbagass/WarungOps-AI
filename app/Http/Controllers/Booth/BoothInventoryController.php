<?php

namespace App\Http\Controllers\Booth;

use App\Http\Controllers\Controller;
use App\Models\Booth;
use App\Models\BoothReadyMenu;
use App\Models\BoothStock;
use App\Models\BoothStockOpname;
use App\Models\Ingredient;
use App\Models\Menu;
use App\Models\Unit;
use App\Services\BoothStockService;
use App\Services\UnitConversionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class BoothInventoryController extends Controller
{
    public function __construct(
        protected BoothStockService $boothStockService,
        protected UnitConversionService $unitConversion
    ) {}

    public function index(Request $request, Booth $booth): View
    {
        $boothPermissions = $request->attributes->get('booth_permissions', [
            'can_restock' => true,
            'can_record_expense' => true,
        ]);

        $stocks = BoothStock::with(['ingredient.baseUnit', 'ingredient.displayUnit'])
            ->where('booth_id', $booth->id)
            ->get()
            ->sortBy(fn ($s) => $s->ingredient->name)
            ->map(function (BoothStock $bs): BoothStock {
                $ing = $bs->ingredient;
                $needed = max(0.0, (float) $bs->target_par_level_base - (float) $bs->current_stock_base);

                $bs->setAttribute('current_display', $this->unitConversion->formatDisplay($ing, (float) $bs->current_stock_base));
                $bs->setAttribute('par_display', $this->unitConversion->formatDisplay($ing, (float) $bs->target_par_level_base));
                $bs->setAttribute('needed_display', $needed > 0 ? $this->unitConversion->formatDisplay($ing, $needed) : '-');
                $bs->setAttribute('warehouse_display', $this->unitConversion->formatDisplay($ing, (float) $ing->warehouse_stock_base));
                $bs->setAttribute('ai_suggested_display', $bs->ai_suggested_par_base !== null
                    ? $this->unitConversion->formatDisplay($ing, (float) $bs->ai_suggested_par_base)
                    : null);
                $bs->setAttribute('needs_restock', $needed > 0.0001);

                return $bs;
            });

        $readyBatchMenus = Menu::with(['recipes.ingredient.displayUnit'])
            ->where('owner_id', $booth->owner_id)
            ->where('fulfillment_type', 'ready_batch')
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(function (Menu $menu) use ($booth): Menu {
                $ready = BoothReadyMenu::where('booth_id', $booth->id)
                    ->where('menu_id', $menu->id)
                    ->first();

                $menu->setAttribute('ready_portions', (int) ($ready?->ready_portions ?? 0));
                $menu->setAttribute('target_ready_portions', (int) ($ready?->target_ready_portions ?? 20));

                return $menu;
            });

        $ingredients = Ingredient::with(['baseUnit', 'displayUnit'])
            ->where('owner_id', $booth->owner_id)
            ->orderBy('name')
            ->get();

        $units = Unit::orderBy('category')->orderBy('base_multiplier')->get();

        // Data stok opname: faktor konversi per satuan (hanya satuan yang kompatibel dengan bahan)
        $opnameRows = $stocks->map(function (BoothStock $bs) use ($units): array {
            $ing = $bs->ingredient;
            $options = [];
            foreach ($units as $u) {
                try {
                    $factor = $this->unitConversion->toBase($ing, 1.0, $u);
                } catch (Throwable) {
                    continue;
                }
                $options[] = ['id' => $u->id, 'symbol' => $u->symbol, 'factor' => $factor];
            }

            return [
                'ingredient_id' => $ing->id,
                'name' => $ing->name,
                'system_base' => round((float) $bs->current_stock_base, 4),
                'system_display' => $bs->current_display,
                'base_symbol' => $ing->baseUnit?->symbol ?? '',
                'unit_cost' => round((float) $ing->avg_cost_per_base_unit, 4),
                'default_unit_id' => $ing->display_unit_id,
                'units' => $options,
            ];
        })->values()->all();

        $recentOpnames = BoothStockOpname::with(['ingredient.baseUnit', 'ingredient.displayUnit', 'recorder'])
            ->where('booth_id', $booth->id)
            ->orderByDesc('id')
            ->limit(12)
            ->get()
            ->map(function (BoothStockOpname $o): BoothStockOpname {
                $o->setAttribute('variance_display', $this->unitConversion->formatDisplay($o->ingredient, abs((float) $o->variance_base)));

                return $o;
            });

        return view('booth.inventory', compact(
            'booth',
            'boothPermissions',
            'stocks',
            'readyBatchMenus',
            'ingredients',
            'units',
            'opnameRows',
            'recentOpnames'
        ));
    }

    /**
     * Stok Opname (Cek Fisik) — sinkronkan stok booth dengan hitungan fisik & hitung selisih biaya.
     */
    public function recordOpname(Request $request, Booth $booth): RedirectResponse
    {
        $perms = $request->attributes->get('booth_permissions', []);
        abort_unless((bool) ($perms['can_restock'] ?? false), 403, 'Anda tidak memiliki izin stok opname pada booth ini.');

        $validated = $request->validate([
            'opname_date' => ['nullable', 'date', 'before_or_equal:today'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.ingredient_id' => ['required', 'integer', 'exists:ingredients,id'],
            'items.*.actual_quantity' => ['required', 'numeric', 'min:0'],
            'items.*.unit_id' => ['required', 'integer', 'exists:units,id'],
            'items.*.reason' => ['nullable', 'string', 'max:150'],
        ], [
            'items.required' => 'Isi minimal satu hasil hitung fisik.',
            'opname_date.before_or_equal' => 'Tanggal opname tidak boleh di masa depan.',
        ]);

        try {
            $result = $this->boothStockService->recordStockOpname(
                $booth,
                $request->user(),
                array_values($validated['items']),
                $validated['opname_date'] ?? null
            );

            $total = $result['total_variance_cost'];
            $label = $total > 0
                ? 'Total kerugian selisih: Rp '.number_format($total, 0, ',', '.')
                : ($total < 0 ? 'Total surplus: Rp '.number_format(abs($total), 0, ',', '.') : 'Tidak ada selisih biaya');

            return back()->with('success', "Stok opname {$result['records']} bahan tersimpan. {$label}.");
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function autoRestock(Request $request, Booth $booth): RedirectResponse
    {
        $perms = $request->attributes->get('booth_permissions', []);
        abort_unless((bool) ($perms['can_restock'] ?? false), 403, 'Anda tidak memiliki izin restock pada booth ini.');

        try {
            $result = $this->boothStockService->autoRestockBooth($booth, $request->user());

            if ($result['restocked_count'] === 0 && empty($result['warnings'])) {
                return back()->with('success', 'Semua stok booth sudah memenuhi Target Par Level.');
            }

            $msg = "Auto-Restock selesai: {$result['restocked_count']} bahan diisi dari Gudang Utama.";
            if (! empty($result['warnings'])) {
                $msg .= ' Catatan: '.implode(' ', $result['warnings']);
            }

            return back()->with('success', $msg);
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function manualRestock(Request $request, Booth $booth): RedirectResponse
    {
        $perms = $request->attributes->get('booth_permissions', []);
        abort_unless((bool) ($perms['can_restock'] ?? false), 403, 'Anda tidak memiliki izin restock pada booth ini.');

        $validated = $request->validate([
            'ingredient_id' => ['required', 'exists:ingredients,id'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'unit_id' => ['required', 'exists:units,id'],
            'reference_note' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $ingredient = Ingredient::where('owner_id', $booth->owner_id)->findOrFail($validated['ingredient_id']);
            $this->boothStockService->manualRestock(
                $booth,
                $ingredient,
                (float) $validated['quantity'],
                (int) $validated['unit_id'],
                $request->user(),
                $validated['reference_note'] ?? null
            );

            return back()->with('success', "Restock manual \"{$ingredient->name}\" ke {$booth->name} berhasil.");
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function returnStock(Request $request, Booth $booth): RedirectResponse
    {
        $perms = $request->attributes->get('booth_permissions', []);
        abort_unless((bool) ($perms['can_restock'] ?? false), 403, 'Anda tidak memiliki izin retur stok pada booth ini.');

        $validated = $request->validate([
            'ingredient_id' => ['required', 'exists:ingredients,id'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'unit_id' => ['required', 'exists:units,id'],
            'reference_note' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $ingredient = Ingredient::where('owner_id', $booth->owner_id)->findOrFail($validated['ingredient_id']);
            $this->boothStockService->returnToWarehouse(
                $booth,
                $ingredient,
                (float) $validated['quantity'],
                (int) $validated['unit_id'],
                $request->user(),
                $validated['reference_note'] ?? null
            );

            return back()->with('success', "Retur \"{$ingredient->name}\" ke Gudang Utama berhasil dicatat.");
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function prepReadyBatch(Request $request, Booth $booth): RedirectResponse
    {
        $perms = $request->attributes->get('booth_permissions', []);
        abort_unless((bool) ($perms['can_restock'] ?? false), 403, 'Anda tidak memiliki izin produksi batch pada booth ini.');

        $validated = $request->validate([
            'menu_id' => ['required', 'exists:menus,id'],
            'portions' => ['required', 'integer', 'min:1', 'max:1000'],
        ]);

        try {
            $menu = Menu::where('owner_id', $booth->owner_id)->findOrFail($validated['menu_id']);
            $ready = $this->boothStockService->prepReadyBatch(
                $booth,
                $menu,
                (int) $validated['portions'],
                $request->user()
            );

            return back()->with('success', "Berhasil masak {$validated['portions']} porsi \"{$menu->name}\". Total siap saji: {$ready->ready_portions} porsi.");
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function updateParLevel(Request $request, Booth $booth, BoothStock $boothStock): RedirectResponse
    {
        abort_unless((int) $boothStock->booth_id === (int) $booth->id, 403);
        abort_unless($request->user()->isOwner(), 403, 'Hanya Owner yang dapat mengubah Target Par Level.');

        $validated = $request->validate([
            'target_par_level' => ['required', 'numeric', 'min:0'],
            'unit_id' => ['required', 'exists:units,id'],
        ]);

        try {
            $boothStock->load('ingredient');
            $parBase = $this->unitConversion->toBase(
                $boothStock->ingredient,
                (float) $validated['target_par_level'],
                (int) $validated['unit_id']
            );

            $boothStock->update(['target_par_level_base' => $parBase]);

            return back()->with('success', "Target Par Level \"{$boothStock->ingredient->name}\" diperbarui.");
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
