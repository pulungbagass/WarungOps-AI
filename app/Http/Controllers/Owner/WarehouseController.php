<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Booth;
use App\Models\BoothStock;
use App\Models\Ingredient;
use App\Models\IngredientUnitConversion;
use App\Models\Unit;
use App\Models\WarehouseStockMovement;
use App\Services\UnitConversionService;
use App\Services\WarehouseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

class WarehouseController extends Controller
{
    public function __construct(
        protected WarehouseService $warehouseService,
        protected UnitConversionService $unitConversion
    ) {}

    public function index(Request $request): View
    {
        $owner = $request->user();
        $units = Unit::orderBy('category')->orderBy('base_multiplier')->get();

        $ingredients = Ingredient::with(['baseUnit', 'displayUnit', 'unitConversions.fromUnit'])
            ->where('owner_id', $owner->id)
            ->orderBy('name')
            ->get()
            ->map(function (Ingredient $ing): Ingredient {
                $ing->setAttribute('warehouse_display', $this->unitConversion->formatDisplay($ing, (float) $ing->warehouse_stock_base));
                $ing->setAttribute('alert_display', $this->unitConversion->formatDisplay($ing, (float) $ing->min_warehouse_alert));

                return $ing;
            });

        return view('owner.warehouse', compact('ingredients', 'units'));
    }

    /**
     * Mutasi stok gudang (dipaginasi di server, dimuat async oleh tabel Mutasi Stok).
     * Hanya pagination 5/10/50 — tanpa pencarian/filter.
     */
    public function movements(Request $request): JsonResponse
    {
        $owner = $request->user();
        $perPage = (int) $request->query('per_page', 10);
        if (! in_array($perPage, [5, 10, 50], true)) {
            $perPage = 10;
        }

        $page = WarehouseStockMovement::with(['ingredient.baseUnit', 'booth', 'user'])
            ->whereHas('ingredient', fn ($q) => $q->where('owner_id', $owner->id))
            ->latest('created_at')
            ->latest('id')
            ->paginate($perPage);

        return response()->json([
            'data' => $page->getCollection()->map(function (WarehouseStockMovement $mv): array {
                $qty = (float) $mv->quantity_base;

                return [
                    'id' => $mv->id,
                    'time' => $mv->created_at?->format('d/m H:i'),
                    'ingredient' => $mv->ingredient?->name,
                    'type' => $mv->type,
                    'booth' => $mv->booth?->code ?? 'GUDANG',
                    'is_in' => $qty >= 0,
                    'qty_label' => ($qty >= 0 ? '+' : '').number_format($qty, 2, ',', '.').' '.($mv->ingredient?->baseUnit?->symbol ?? ''),
                    'note' => $mv->reference_note,
                    'user' => $mv->user?->name,
                ];
            })->values(),
            'total' => $page->total(),
            'from' => $page->firstItem() ?? 0,
            'to' => $page->lastItem() ?? 0,
            'page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $perPage,
        ]);
    }

    public function storeIngredient(Request $request): RedirectResponse
    {
        $owner = $request->user();

        $validated = $request->validate([
            'sku' => ['required', 'string', 'max:50', 'unique:ingredients,sku'],
            'name' => ['required', 'string', 'max:150'],
            'item_type' => ['required', 'in:raw_material,retail_goods,addon_item'],
            'description' => ['nullable', 'string'],
            'base_unit_id' => ['required', 'exists:units,id'],
            'display_unit_id' => ['required', 'exists:units,id'],
            'min_warehouse_alert' => ['required', 'numeric', 'min:0'],
            'avg_cost_per_base_unit' => ['required', 'numeric', 'min:0'],
            'default_addon_price' => ['required', 'numeric', 'min:0'],
            'custom_from_unit_id' => ['nullable', 'exists:units,id'],
            'custom_conversion_factor' => ['nullable', 'numeric', 'gt:0'],
        ]);

        try {
            DB::transaction(function () use ($owner, $validated): void {
                $ingredient = Ingredient::create([
                    'owner_id' => $owner->id,
                    'sku' => strtoupper(trim($validated['sku'])),
                    'name' => trim($validated['name']),
                    'item_type' => $validated['item_type'],
                    'description' => $validated['description'] ?? null,
                    'base_unit_id' => $validated['base_unit_id'],
                    'display_unit_id' => $validated['display_unit_id'],
                    'warehouse_stock_base' => 0,
                    'min_warehouse_alert' => $validated['min_warehouse_alert'],
                    'avg_cost_per_base_unit' => $validated['avg_cost_per_base_unit'],
                    'default_addon_price' => $validated['default_addon_price'],
                ]);

                if (! empty($validated['custom_from_unit_id']) && ! empty($validated['custom_conversion_factor'])) {
                    IngredientUnitConversion::updateOrCreate(
                        [
                            'ingredient_id' => $ingredient->id,
                            'from_unit_id' => $validated['custom_from_unit_id'],
                        ],
                        ['conversion_factor' => $validated['custom_conversion_factor']]
                    );
                }

                // Initialize booth_stocks rows for all existing booths of this owner
                foreach (Booth::where('owner_id', $owner->id)->get() as $booth) {
                    BoothStock::firstOrCreate(
                        ['booth_id' => $booth->id, 'ingredient_id' => $ingredient->id],
                        ['current_stock_base' => 0, 'target_par_level_base' => 0]
                    );
                }
            });

            return back()->with('success', 'Bahan baku berhasil ditambahkan ke Gudang Utama & diindeks ke AI.');
        } catch (Throwable $e) {
            return back()->withInput()->with('error', 'Gagal menambah bahan: '.$e->getMessage());
        }
    }

    public function updateIngredient(Request $request, Ingredient $ingredient): RedirectResponse
    {
        abort_unless((int) $ingredient->owner_id === (int) $request->user()->id, 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'item_type' => ['required', 'in:raw_material,retail_goods,addon_item'],
            'description' => ['nullable', 'string'],
            'display_unit_id' => ['required', 'exists:units,id'],
            'min_warehouse_alert' => ['required', 'numeric', 'min:0'],
            'default_addon_price' => ['required', 'numeric', 'min:0'],
        ]);

        $ingredient->update($validated);

        return back()->with('success', "Data bahan \"{$ingredient->name}\" berhasil diperbarui.");
    }

    public function purchaseIn(Request $request, Ingredient $ingredient): RedirectResponse
    {
        abort_unless((int) $ingredient->owner_id === (int) $request->user()->id, 403);

        $validated = $request->validate([
            'quantity' => ['required', 'numeric', 'gt:0'],
            'unit_id' => ['required', 'exists:units,id'],
            'total_cost' => ['required', 'numeric', 'min:0'],
            'reference_note' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $this->warehouseService->purchaseIn(
                $ingredient,
                (float) $validated['quantity'],
                (int) $validated['unit_id'],
                (float) $validated['total_cost'],
                $request->user(),
                $validated['reference_note'] ?? null,
                costIsTotal: true
            );

            return back()->with('success', "Pembelian stok \"{$ingredient->name}\" dicatat & HPP menu terkait otomatis diperbarui.");
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function adjustStock(Request $request, Ingredient $ingredient): RedirectResponse
    {
        abort_unless((int) $ingredient->owner_id === (int) $request->user()->id, 403);

        $validated = $request->validate([
            'type' => ['required', 'in:adjustment,waste'],
            'quantity' => ['required', 'numeric', 'not_in:0'],
            'unit_id' => ['required', 'exists:units,id'],
            'reference_note' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $this->warehouseService->adjustStock(
                $ingredient,
                (float) $validated['quantity'],
                (int) $validated['unit_id'],
                $validated['type'],
                $request->user(),
                $validated['reference_note'] ?? null
            );

            return back()->with('success', "Penyesuaian stok \"{$ingredient->name}\" berhasil disimpan.");
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function storeCustomConversion(Request $request, Ingredient $ingredient): RedirectResponse
    {
        abort_unless((int) $ingredient->owner_id === (int) $request->user()->id, 403);

        $validated = $request->validate([
            'from_unit_id' => ['required', 'exists:units,id'],
            'conversion_factor' => ['required', 'numeric', 'gt:0'],
        ]);

        IngredientUnitConversion::updateOrCreate(
            [
                'ingredient_id' => $ingredient->id,
                'from_unit_id' => $validated['from_unit_id'],
            ],
            [
                'conversion_factor' => $validated['conversion_factor'],
            ]
        );

        return back()->with('success', "Konversi satuan khusus untuk \"{$ingredient->name}\" berhasil disimpan.");
    }
}
