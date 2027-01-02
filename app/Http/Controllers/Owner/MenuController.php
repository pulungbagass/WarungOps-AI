<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Ingredient;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuRecipe;
use App\Models\Unit;
use App\Services\UnitConversionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class MenuController extends Controller
{
    public function __construct(
        protected UnitConversionService $unitConversion
    ) {}

    public function index(Request $request): View
    {
        $owner = $request->user();

        $categories = MenuCategory::where('owner_id', $owner->id)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $menus = Menu::with(['category', 'recipes.ingredient.baseUnit', 'recipes.inputUnit'])
            ->where('owner_id', $owner->id)
            ->orderBy('name')
            ->get();

        $ingredients = Ingredient::with(['baseUnit', 'displayUnit', 'unitConversions.fromUnit'])
            ->where('owner_id', $owner->id)
            ->orderBy('name')
            ->get();

        $units = Unit::orderBy('category')->orderBy('base_multiplier')->get();

        return view('owner.menus', compact('categories', 'menus', 'ingredients', 'units'));
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $slug = Str::slug($validated['name']);
        if (MenuCategory::where('slug', $slug)->exists()) {
            $slug .= '-'.$request->user()->id.'-'.Str::lower(Str::random(3));
        }

        MenuCategory::create([
            'owner_id' => $request->user()->id,
            'name' => trim($validated['name']),
            'slug' => $slug,
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
        ]);

        return back()->with('success', 'Kategori menu berhasil ditambahkan.');
    }

    public function store(Request $request): RedirectResponse
    {
        $owner = $request->user();

        $validated = $request->validate([
            'sku' => ['required', 'string', 'max:50', 'unique:menus,sku'],
            'name' => ['required', 'string', 'max:150'],
            'category_id' => ['nullable', Rule::exists('menu_categories', 'id')->where('owner_id', $owner->id)],
            'description' => ['nullable', 'string'],
            'fulfillment_type' => ['required', 'in:made_to_order,ready_batch,direct_retail'],
            'selling_price' => ['required', 'numeric', 'min:0'],
            'recipes' => ['required', 'array', 'min:1'],
            'recipes.*.ingredient_id' => ['required', Rule::exists('ingredients', 'id')->where('owner_id', $owner->id)],
            'recipes.*.input_unit_id' => ['required', 'exists:units,id'],
            'recipes.*.input_quantity' => ['required', 'numeric', 'gt:0'],
            'recipes.*.is_removable' => ['nullable', 'boolean'],
        ], [
            'recipes.required' => 'Menu wajib memiliki minimal 1 bahan baku resep (BOM).',
        ]);

        try {
            DB::transaction(function () use ($owner, $validated): void {
                $menu = Menu::create([
                    'owner_id' => $owner->id,
                    'category_id' => $validated['category_id'] ?? null,
                    'sku' => strtoupper(trim($validated['sku'])),
                    'name' => trim($validated['name']),
                    'description' => $validated['description'] ?? null,
                    'fulfillment_type' => $validated['fulfillment_type'],
                    'selling_price' => $validated['selling_price'],
                    'calculated_hpp' => 0,
                    'is_active' => true,
                ]);

                foreach ($validated['recipes'] as $row) {
                    $ing = Ingredient::where('owner_id', $owner->id)->findOrFail($row['ingredient_id']);
                    $qtyBase = $this->unitConversion->toBase($ing, (float) $row['input_quantity'], (int) $row['input_unit_id']);

                    MenuRecipe::updateOrCreate(
                        ['menu_id' => $menu->id, 'ingredient_id' => $ing->id],
                        [
                            'input_unit_id' => $row['input_unit_id'],
                            'input_quantity' => $row['input_quantity'],
                            'quantity_base' => $qtyBase,
                            'is_removable' => (bool) ($row['is_removable'] ?? false),
                        ]
                    );
                }

                $this->unitConversion->recalculateMenuHpp($menu);
            });

            return back()->with('success', 'Menu & resep BOM berhasil disimpan dengan kalkulasi HPP otomatis.');
        } catch (Throwable $e) {
            return back()->withInput()->with('error', 'Gagal menyimpan menu: '.$e->getMessage());
        }
    }

    public function update(Request $request, Menu $menu): RedirectResponse
    {
        $owner = $request->user();
        abort_unless((int) $menu->owner_id === (int) $owner->id, 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'category_id' => ['nullable', Rule::exists('menu_categories', 'id')->where('owner_id', $owner->id)],
            'description' => ['nullable', 'string'],
            'fulfillment_type' => ['required', 'in:made_to_order,ready_batch,direct_retail'],
            'selling_price' => ['required', 'numeric', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'recipes' => ['required', 'array', 'min:1'],
            'recipes.*.ingredient_id' => ['required', Rule::exists('ingredients', 'id')->where('owner_id', $owner->id)],
            'recipes.*.input_unit_id' => ['required', 'exists:units,id'],
            'recipes.*.input_quantity' => ['required', 'numeric', 'gt:0'],
            'recipes.*.is_removable' => ['nullable', 'boolean'],
        ]);

        try {
            DB::transaction(function () use ($owner, $menu, $validated): void {
                $menu->update([
                    'name' => trim($validated['name']),
                    'category_id' => $validated['category_id'] ?? null,
                    'description' => $validated['description'] ?? null,
                    'fulfillment_type' => $validated['fulfillment_type'],
                    'selling_price' => $validated['selling_price'],
                    'is_active' => (bool) ($validated['is_active'] ?? false),
                ]);

                $menu->recipes()->delete();

                foreach ($validated['recipes'] as $row) {
                    $ing = Ingredient::where('owner_id', $owner->id)->findOrFail($row['ingredient_id']);
                    $qtyBase = $this->unitConversion->toBase($ing, (float) $row['input_quantity'], (int) $row['input_unit_id']);

                    MenuRecipe::create([
                        'menu_id' => $menu->id,
                        'ingredient_id' => $ing->id,
                        'input_unit_id' => $row['input_unit_id'],
                        'input_quantity' => $row['input_quantity'],
                        'quantity_base' => $qtyBase,
                        'is_removable' => (bool) ($row['is_removable'] ?? false),
                    ]);
                }

                $this->unitConversion->recalculateMenuHpp($menu);
            });

            return back()->with('success', "Menu \"{$menu->name}\" & HPP berhasil diperbarui.");
        } catch (Throwable $e) {
            return back()->with('error', 'Gagal memperbarui menu: '.$e->getMessage());
        }
    }

    public function destroy(Request $request, Menu $menu): RedirectResponse
    {
        abort_unless((int) $menu->owner_id === (int) $request->user()->id, 403);
        $menu->delete();

        return back()->with('success', "Menu \"{$menu->name}\" berhasil diarsipkan.");
    }
}
