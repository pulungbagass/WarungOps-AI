<?php

namespace Database\Seeders;

use App\Models\Booth;
use App\Models\BoothExpense;
use App\Models\BoothReadyMenu;
use App\Models\BoothStock;
use App\Models\BoothStockOpname;
use App\Models\CashierShift;
use App\Models\Ingredient;
use App\Models\IngredientUnitConversion;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuRecipe;
use App\Models\OperationalNote;
use App\Models\Role;
use App\Models\ShiftLeaveRecord;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Models\TransactionItemModifier;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserBoothAssignment;
use App\Models\WarehouseStockMovement;
use App\Services\BoothStockService;
use App\Services\EmbeddingService;
use App\Services\RecapService;
use App\Services\UnitConversionService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $embeddingService = app(EmbeddingService::class);
        $unitConversion = app(UnitConversionService::class);
        $recapService = app(RecapService::class);

        // Nonaktifkan panggilan API otomatis saat bulk insert agar cepat
        EmbeddingService::$autoSyncEnabled = false;

        // ====================================================================
        // 1. ROLES
        // ====================================================================
        $ownerRole = Role::updateOrCreate(
            ['name' => Role::OWNER],
            [
                'display_name' => 'Pemilik Usaha (Owner)',
                'permissions' => ['*'],
            ]
        );

        $cashierRole = Role::updateOrCreate(
            ['name' => Role::CASHIER],
            [
                'display_name' => 'Kasir Booth',
                'permissions' => ['pos', 'booth_stock', 'ready_batch', 'booth_expense'],
            ]
        );

        // ====================================================================
        // 2. STANDARD UNITS
        // ====================================================================
        $unitsData = [
            ['name' => 'Gram', 'symbol' => 'gr', 'category' => 'weight', 'base_multiplier' => 1, 'is_base_unit' => true],
            ['name' => 'Ons', 'symbol' => 'ons', 'category' => 'weight', 'base_multiplier' => 100, 'is_base_unit' => false],
            ['name' => 'Kilogram', 'symbol' => 'kg', 'category' => 'weight', 'base_multiplier' => 1000, 'is_base_unit' => false],
            ['name' => 'Mililiter', 'symbol' => 'ml', 'category' => 'volume', 'base_multiplier' => 1, 'is_base_unit' => true],
            ['name' => 'Liter', 'symbol' => 'L', 'category' => 'volume', 'base_multiplier' => 1000, 'is_base_unit' => false],
            ['name' => 'Pcs', 'symbol' => 'pcs', 'category' => 'unit', 'base_multiplier' => 1, 'is_base_unit' => true],
            ['name' => 'Bungkus', 'symbol' => 'bks', 'category' => 'unit', 'base_multiplier' => 1, 'is_base_unit' => false],
            ['name' => 'Botol', 'symbol' => 'btl', 'category' => 'unit', 'base_multiplier' => 1, 'is_base_unit' => false],
        ];

        $units = [];
        foreach ($unitsData as $u) {
            $units[$u['symbol']] = Unit::updateOrCreate(['symbol' => $u['symbol']], $u);
        }

        // ====================================================================
        // 3. USERS (1 OWNER & 4 KASIR) + PRESENCE TRACKING
        // ====================================================================
        $owner = User::updateOrCreate(
            ['email' => 'owner@warungops.id'],
            [
                'role_id' => $ownerRole->id,
                'created_by' => null,
                'name' => 'Budi Santoso',
                'phone' => '081234567890',
                'password' => Hash::make('password123'),
                'pin_code' => Hash::make('112233'),
                'is_active' => true,
                'last_seen_at' => now(),
                'email_verified_at' => now(),
            ]
        );

        $cashiersData = [
            ['email' => 'siti@warungops.id', 'name' => 'Siti Aminah', 'phone' => '081298765432', 'pin' => '123456', 'last_seen_at' => now()->subMinute()],
            ['email' => 'rizky@warungops.id', 'name' => 'Rizky Pratama', 'phone' => '081355554444', 'pin' => '654321', 'last_seen_at' => now()->subHours(2)],
            ['email' => 'dewi@warungops.id', 'name' => 'Dewi Lestari', 'phone' => '081577778888', 'pin' => '111222', 'last_seen_at' => now()->subMinutes(2)],
            ['email' => 'agus@warungops.id', 'name' => 'Agus Setiawan', 'phone' => '081799990000', 'pin' => '333444', 'last_seen_at' => now()->subDay()],
        ];

        $cashiers = [];
        foreach ($cashiersData as $c) {
            $cashiers[$c['email']] = User::updateOrCreate(
                ['email' => $c['email']],
                [
                    'role_id' => $cashierRole->id,
                    'created_by' => $owner->id,
                    'name' => $c['name'],
                    'phone' => $c['phone'],
                    'password' => Hash::make('password123'),
                    ...User::pinAttributes($c['pin']),
                    'is_active' => true,
                    'last_seen_at' => $c['last_seen_at'],
                    'email_verified_at' => now(),
                ]
            );
        }

        // ====================================================================
        // 4. BOOTHS (4 CABANG REALISTIS)
        // ====================================================================
        $boothsData = [
            [
                'code' => 'BOOTH-01',
                'name' => 'WarungOps Utama — Kemang',
                'business_mode' => 'hybrid',
                'address' => 'Jl. Kemang Raya No. 18, Jakarta Selatan',
            ],
            [
                'code' => 'BOOTH-02',
                'name' => 'WarungOps Express — Stasiun Tebet',
                'business_mode' => 'fnb_kitchen',
                'address' => 'Selasar Pintu Timur Stasiun Tebet, Jakarta Selatan',
            ],
            [
                'code' => 'BOOTH-03',
                'name' => 'WarungOps Plaza — Blok M',
                'business_mode' => 'hybrid',
                'address' => 'Area Kuliner Lt. LG Blok M Square, Jakarta Selatan',
            ],
            [
                'code' => 'BOOTH-04',
                'name' => 'WarungOps Corner — Cilandak',
                'business_mode' => 'retail_kelontong',
                'address' => 'Jl. TB Simatupang No. 45, Cilandak Timur',
            ],
        ];

        $booths = [];
        foreach ($boothsData as $b) {
            $booths[$b['code']] = Booth::updateOrCreate(
                ['code' => $b['code']],
                [
                    'owner_id' => $owner->id,
                    'name' => $b['name'],
                    'business_mode' => $b['business_mode'],
                    'address' => $b['address'],
                    'is_active' => true,
                ]
            );
        }

        // Set active_booth_id untuk simulasi kasir sedang Online / jaga
        $cashiers['siti@warungops.id']->update(['active_booth_id' => $booths['BOOTH-01']->id]);
        $cashiers['dewi@warungops.id']->update(['active_booth_id' => $booths['BOOTH-03']->id]);
        $cashiers['rizky@warungops.id']->update(['active_booth_id' => null]);
        $cashiers['agus@warungops.id']->update(['active_booth_id' => null]);

        // Penugasan Kasir per Booth
        $assignments = [
            [$cashiers['siti@warungops.id'], $booths['BOOTH-01'], true, true],
            [$cashiers['siti@warungops.id'], $booths['BOOTH-02'], true, true],
            [$cashiers['rizky@warungops.id'], $booths['BOOTH-02'], true, false],
            [$cashiers['dewi@warungops.id'], $booths['BOOTH-03'], true, true],
            [$cashiers['dewi@warungops.id'], $booths['BOOTH-01'], false, true],
            [$cashiers['agus@warungops.id'], $booths['BOOTH-04'], true, true],
            [$cashiers['agus@warungops.id'], $booths['BOOTH-03'], true, false],
        ];

        foreach ($assignments as [$user, $booth, $canRestock, $canExpense]) {
            UserBoothAssignment::updateOrCreate(
                ['user_id' => $user->id, 'booth_id' => $booth->id],
                ['can_restock' => $canRestock, 'can_record_expense' => $canExpense]
            );
        }

        // ====================================================================
        // 5. INGREDIENTS & BARANG GUDANG UTAMA (28 ITEM)
        // ====================================================================
        $ingredientsSeed = [
            ['sku' => 'BHN-AYAM', 'name' => 'Ayam Fillet Dada', 'item_type' => 'raw_material', 'description' => 'Daging ayam fillet segar tanpa tulang.', 'base' => 'gr', 'display' => 'kg', 'wh_stock' => 45000, 'min_alert' => 10000, 'avg_cost' => 55.00, 'addon_price' => 6000, 'par' => 6000, 'cur_ratio' => 0.65],
            ['sku' => 'BHN-SAPI', 'name' => 'Daging Sapi Iris', 'item_type' => 'raw_material', 'description' => 'Daging sapi segar untuk soto, bakso urat, dan nasi goreng.', 'base' => 'gr', 'display' => 'kg', 'wh_stock' => 6000, 'min_alert' => 8000, 'avg_cost' => 125.00, 'addon_price' => 10000, 'par' => 3000, 'cur_ratio' => 0.50],
            ['sku' => 'BHN-MIE', 'name' => 'Mie Telor Keriting', 'item_type' => 'raw_material', 'description' => 'Mie telor kenyal produksi rumahan, 1 bks = 200 gr.', 'base' => 'gr', 'display' => 'bks', 'wh_stock' => 32000, 'min_alert' => 6000, 'avg_cost' => 25.00, 'addon_price' => 4000, 'custom_unit' => ['bks' => 200], 'par' => 4000, 'cur_ratio' => 0.60],
            ['sku' => 'BHN-BERAS', 'name' => 'Beras Pandan Wangi', 'item_type' => 'raw_material', 'description' => 'Beras pulen wangi untuk nasi putih dan nasi goreng.', 'base' => 'gr', 'display' => 'kg', 'wh_stock' => 80000, 'min_alert' => 15000, 'avg_cost' => 16.00, 'addon_price' => 5000, 'par' => 10000, 'cur_ratio' => 0.85],
            ['sku' => 'BHN-BAKSO', 'name' => 'Bakso Sapi Halus', 'item_type' => 'addon_item', 'description' => 'Bakso sapi kenyal siap rebus isi daging sapi asli.', 'base' => 'pcs', 'display' => 'pcs', 'wh_stock' => 400, 'min_alert' => 80, 'avg_cost' => 1800.00, 'addon_price' => 4000, 'par' => 60, 'cur_ratio' => 0.70],
            ['sku' => 'BHN-PANGSIT', 'name' => 'Pangsit Goreng Krispi', 'item_type' => 'addon_item', 'description' => 'Pangsit goreng isi ayam cincang untuk topping mie.', 'base' => 'pcs', 'display' => 'pcs', 'wh_stock' => 350, 'min_alert' => 60, 'avg_cost' => 1200.00, 'addon_price' => 3000, 'par' => 50, 'cur_ratio' => 0.90],
            ['sku' => 'BHN-TELUR', 'name' => 'Telur Ayam Negeri', 'item_type' => 'addon_item', 'description' => 'Telur ayam utuh untuk ceplok, dadar, atau rebus.', 'base' => 'pcs', 'display' => 'pcs', 'wh_stock' => 480, 'min_alert' => 60, 'avg_cost' => 2000.00, 'addon_price' => 4000, 'par' => 60, 'cur_ratio' => 0.55],
            ['sku' => 'BHN-SAWI', 'name' => 'Sawi Hijau Caisim', 'item_type' => 'raw_material', 'description' => 'Sayur sawi hijau segar untuk pelengkap mie dan nasi goreng.', 'base' => 'gr', 'display' => 'ons', 'wh_stock' => 12000, 'min_alert' => 2500, 'avg_cost' => 18.00, 'addon_price' => 2000, 'par' => 1500, 'cur_ratio' => 0.75],
            ['sku' => 'BHN-KOL', 'name' => 'Kol / Kubis Segar', 'item_type' => 'raw_material', 'description' => 'Irisan kol segar untuk soto, nasi goreng, dan lalapan.', 'base' => 'gr', 'display' => 'kg', 'wh_stock' => 10000, 'min_alert' => 2000, 'avg_cost' => 12.00, 'addon_price' => 1500, 'par' => 1500, 'cur_ratio' => 0.80],
            ['sku' => 'BHN-KECAP', 'name' => 'Kecap Manis Premium', 'item_type' => 'raw_material', 'description' => 'Kecap manis kental kedelai hitam, 1 botol = 600 ml.', 'base' => 'ml', 'display' => 'btl', 'wh_stock' => 18000, 'min_alert' => 3600, 'avg_cost' => 35.00, 'addon_price' => 0, 'custom_unit' => ['btl' => 600], 'par' => 1800, 'cur_ratio' => 1.00],
            ['sku' => 'BHN-MINYAK', 'name' => 'Minyak Goreng Sawit', 'item_type' => 'raw_material', 'description' => 'Minyak goreng jernih untuk menumis dan menggoreng.', 'base' => 'ml', 'display' => 'L', 'wh_stock' => 35000, 'min_alert' => 8000, 'avg_cost' => 18.00, 'addon_price' => 0, 'par' => 4000, 'cur_ratio' => 0.90],
            ['sku' => 'BHN-SAMBAL', 'name' => 'Sambal Bawang Pedas', 'item_type' => 'raw_material', 'description' => 'Sambal bawang cabai rawit merah ulek segar.', 'base' => 'gr', 'display' => 'gr', 'wh_stock' => 9000, 'min_alert' => 2000, 'avg_cost' => 45.00, 'addon_price' => 3000, 'par' => 1200, 'cur_ratio' => 0.50],
            ['sku' => 'BHN-BWGRG', 'name' => 'Bawang Merah Goreng', 'item_type' => 'raw_material', 'description' => 'Bawang merah goreng renyah untuk taburan.', 'base' => 'gr', 'display' => 'gr', 'wh_stock' => 5000, 'min_alert' => 1000, 'avg_cost' => 80.00, 'addon_price' => 2500, 'par' => 600, 'cur_ratio' => 0.85],
            ['sku' => 'BHN-BUMBU-ST', 'name' => 'Bumbu Soto Kuning', 'item_type' => 'raw_material', 'description' => 'Pasta bumbu soto ayam kunyit jahe serai.', 'base' => 'gr', 'display' => 'gr', 'wh_stock' => 4000, 'min_alert' => 800, 'avg_cost' => 65.00, 'addon_price' => 0, 'par' => 500, 'cur_ratio' => 0.95],
            ['sku' => 'BHN-SOUN', 'name' => 'Soun Kaca', 'item_type' => 'raw_material', 'description' => 'Soun kering untuk pelengkap soto ayam.', 'base' => 'gr', 'display' => 'bks', 'wh_stock' => 6000, 'min_alert' => 1000, 'avg_cost' => 30.00, 'addon_price' => 2000, 'custom_unit' => ['bks' => 250], 'par' => 750, 'cur_ratio' => 0.80],
            ['sku' => 'BHN-DIMSUM', 'name' => 'Dimsum Ayam Jamur (Mentah)', 'item_type' => 'raw_material', 'description' => 'Dimsum ayam beku siap kukus satuan pcs.', 'base' => 'pcs', 'display' => 'pcs', 'wh_stock' => 300, 'min_alert' => 60, 'avg_cost' => 2200.00, 'addon_price' => 4000, 'par' => 60, 'cur_ratio' => 0.70],
            ['sku' => 'BHN-KOPI', 'name' => 'Kopi Espresso House Blend', 'item_type' => 'raw_material', 'description' => 'Biji kopi arabika-robusta 70:30, 1 bks = 500 gr.', 'base' => 'gr', 'display' => 'bks', 'wh_stock' => 1500, 'min_alert' => 2500, 'avg_cost' => 180.00, 'addon_price' => 5000, 'custom_unit' => ['bks' => 500], 'par' => 1500, 'cur_ratio' => 0.60],
            ['sku' => 'BHN-SUSU', 'name' => 'Susu UHT Full Cream', 'item_type' => 'raw_material', 'description' => 'Susu cair full cream untuk kopi susu dan matcha.', 'base' => 'ml', 'display' => 'L', 'wh_stock' => 48000, 'min_alert' => 8000, 'avg_cost' => 19.00, 'addon_price' => 4000, 'par' => 6000, 'cur_ratio' => 0.75],
            ['sku' => 'BHN-AREN', 'name' => 'Sirup Gula Aren Organik', 'item_type' => 'raw_material', 'description' => 'Gula aren cair murni untuk minuman kopi & teh.', 'base' => 'ml', 'display' => 'L', 'wh_stock' => 15000, 'min_alert' => 2500, 'avg_cost' => 30.00, 'addon_price' => 3000, 'par' => 2000, 'cur_ratio' => 0.80],
            ['sku' => 'BHN-MATCHA', 'name' => 'Bubuk Matcha Jepang', 'item_type' => 'raw_material', 'description' => 'Bubuk teh hijau matcha grade kuliner.', 'base' => 'gr', 'display' => 'gr', 'wh_stock' => 3500, 'min_alert' => 700, 'avg_cost' => 260.00, 'addon_price' => 5000, 'par' => 500, 'cur_ratio' => 0.85],
            ['sku' => 'BHN-TEH', 'name' => 'Daun Teh Hitam Melati', 'item_type' => 'raw_material', 'description' => 'Teh tubruk wangi melati untuk es teh & lemon tea.', 'base' => 'gr', 'display' => 'gr', 'wh_stock' => 5000, 'min_alert' => 1000, 'avg_cost' => 50.00, 'addon_price' => 0, 'par' => 800, 'cur_ratio' => 0.90],
            ['sku' => 'BHN-LEMON', 'name' => 'Sirup Lemon Konsentrat', 'item_type' => 'raw_material', 'description' => 'Ekstrak perasan lemon untuk es lemon tea.', 'base' => 'ml', 'display' => 'btl', 'wh_stock' => 6000, 'min_alert' => 1200, 'avg_cost' => 45.00, 'addon_price' => 3000, 'custom_unit' => ['btl' => 500], 'par' => 1000, 'cur_ratio' => 0.85],
            ['sku' => 'BHN-ES', 'name' => 'Es Batu Kristal', 'item_type' => 'raw_material', 'description' => 'Es batu kristal food grade kemasan karung.', 'base' => 'gr', 'display' => 'kg', 'wh_stock' => 80000, 'min_alert' => 15000, 'avg_cost' => 3.00, 'addon_price' => 0, 'par' => 15000, 'cur_ratio' => 0.90],
            ['sku' => 'ADD-KERUPUK', 'name' => 'Kerupuk Bawang Kaleng', 'item_type' => 'addon_item', 'description' => 'Kerupuk bawang renyah satuan pcs.', 'base' => 'pcs', 'display' => 'pcs', 'wh_stock' => 400, 'min_alert' => 60, 'avg_cost' => 1200.00, 'addon_price' => 2500, 'par' => 50, 'cur_ratio' => 0.80],
            ['sku' => 'RTL-AQUA', 'name' => 'Air Mineral Botol 600ml', 'item_type' => 'retail_goods', 'description' => 'Air mineral kemasan botol 600ml siap jual.', 'base' => 'pcs', 'display' => 'pcs', 'wh_stock' => 240, 'min_alert' => 48, 'avg_cost' => 2500.00, 'addon_price' => 5000, 'par' => 36, 'cur_ratio' => 0.70],
            ['sku' => 'RTL-TEHBOTOL', 'name' => 'Teh Kotak 300ml', 'item_type' => 'retail_goods', 'description' => 'Minuman teh kemasan kotak siap minum.', 'base' => 'pcs', 'display' => 'pcs', 'wh_stock' => 180, 'min_alert' => 36, 'avg_cost' => 3200.00, 'addon_price' => 6000, 'par' => 30, 'cur_ratio' => 0.75],
            ['sku' => 'RTL-ROTI', 'name' => 'Roti Sobek Cokelat', 'item_type' => 'retail_goods', 'description' => 'Roti manis kemasan isi cokelat siap jual.', 'base' => 'pcs', 'display' => 'pcs', 'wh_stock' => 100, 'min_alert' => 20, 'avg_cost' => 5500.00, 'addon_price' => 10000, 'par' => 20, 'cur_ratio' => 0.65],
            ['sku' => 'RTL-KERIPIK', 'name' => 'Keripik Singkong Balado', 'item_type' => 'retail_goods', 'description' => 'Camilan keripik singkong pedas manis kemasan 100gr.', 'base' => 'pcs', 'display' => 'pcs', 'wh_stock' => 140, 'min_alert' => 25, 'avg_cost' => 6500.00, 'addon_price' => 12000, 'par' => 24, 'cur_ratio' => 0.80],
        ];

        $ingredients = [];
        foreach ($ingredientsSeed as $row) {
            $ing = Ingredient::updateOrCreate(
                ['sku' => $row['sku']],
                [
                    'owner_id' => $owner->id,
                    'name' => $row['name'],
                    'item_type' => $row['item_type'],
                    'description' => $row['description'],
                    'base_unit_id' => $units[$row['base']]->id,
                    'display_unit_id' => $units[$row['display']]->id,
                    'warehouse_stock_base' => $row['wh_stock'],
                    'min_warehouse_alert' => $row['min_alert'],
                    'avg_cost_per_base_unit' => $row['avg_cost'],
                    'default_addon_price' => $row['addon_price'],
                ]
            );

            foreach (($row['custom_unit'] ?? []) as $sym => $factor) {
                IngredientUnitConversion::updateOrCreate(
                    ['ingredient_id' => $ing->id, 'from_unit_id' => $units[$sym]->id],
                    ['conversion_factor' => $factor]
                );
            }

            if (! WarehouseStockMovement::where('ingredient_id', $ing->id)->where('type', 'purchase_in')->exists()) {
                WarehouseStockMovement::create([
                    'ingredient_id' => $ing->id,
                    'booth_id' => null,
                    'user_id' => $owner->id,
                    'type' => 'purchase_in',
                    'quantity_base' => $row['wh_stock'],
                    'unit_cost' => $row['avg_cost'],
                    'reference_note' => 'Stok awal pembukaan gudang pusat',
                    'created_at' => now()->subDays(32),
                ]);
            }

            foreach ($booths as $code => $booth) {
                $multiplier = match ($code) {
                    'BOOTH-01' => 1.0,
                    'BOOTH-02' => 0.8,
                    'BOOTH-03' => 0.9,
                    default => 0.6,
                };
                $par = round($row['par'] * $multiplier, 2);
                $cur = round($par * $row['cur_ratio'], 2);

                BoothStock::updateOrCreate(
                    ['booth_id' => $booth->id, 'ingredient_id' => $ing->id],
                    [
                        'current_stock_base' => $cur,
                        'target_par_level_base' => $par,
                        'last_restocked_at' => now()->subDays(rand(1, 3)),
                    ]
                );
            }

            $ingredients[$row['sku']] = $ing;
        }

        // ====================================================================
        // 6. KATEGORI & 20 MENU REALISTIS + BOM RECIPES
        // ====================================================================
        $categories = [
            'food' => MenuCategory::updateOrCreate(['slug' => Str::slug('Makanan Utama')], ['owner_id' => $owner->id, 'name' => 'Makanan Utama', 'sort_order' => 1]),
            'snack' => MenuCategory::updateOrCreate(['slug' => Str::slug('Camilan & Gorengan')], ['owner_id' => $owner->id, 'name' => 'Camilan & Gorengan', 'sort_order' => 2]),
            'drink' => MenuCategory::updateOrCreate(['slug' => Str::slug('Minuman & Kopi')], ['owner_id' => $owner->id, 'name' => 'Minuman & Kopi', 'sort_order' => 3]),
            'batch' => MenuCategory::updateOrCreate(['slug' => Str::slug('Siap Saji Batch')], ['owner_id' => $owner->id, 'name' => 'Siap Saji (Batch)', 'sort_order' => 4]),
            'retail' => MenuCategory::updateOrCreate(['slug' => Str::slug('Retail & Kemasan')], ['owner_id' => $owner->id, 'name' => 'Retail & Kemasan', 'sort_order' => 5]),
        ];

        $menusSeed = [
            ['sku' => 'MNU-MIEAYAM', 'category' => 'food', 'name' => 'Mie Ayam Jamur Spesial', 'description' => 'Mie telor kenyal dengan topping ayam fillet kecap, sawi hijau, bawang goreng, dan sambal bawang.', 'fulfillment_type' => 'made_to_order', 'selling_price' => 18000, 'recipes' => [['sku' => 'BHN-MIE', 'unit' => 'gr', 'qty' => 150, 'removable' => false], ['sku' => 'BHN-AYAM', 'unit' => 'gr', 'qty' => 70, 'removable' => false], ['sku' => 'BHN-SAWI', 'unit' => 'gr', 'qty' => 40, 'removable' => true], ['sku' => 'BHN-KECAP', 'unit' => 'ml', 'qty' => 15, 'removable' => true], ['sku' => 'BHN-BWGRG', 'unit' => 'gr', 'qty' => 5, 'removable' => true], ['sku' => 'BHN-SAMBAL', 'unit' => 'gr', 'qty' => 15, 'removable' => true]]],
            ['sku' => 'MNU-MIEBAKSO', 'category' => 'food', 'name' => 'Mie Ayam Bakso Komplit', 'description' => 'Mie ayam spesial ditambah 3 butir bakso sapi halus dan pangsit goreng.', 'fulfillment_type' => 'made_to_order', 'selling_price' => 24000, 'recipes' => [['sku' => 'BHN-MIE', 'unit' => 'gr', 'qty' => 150, 'removable' => false], ['sku' => 'BHN-AYAM', 'unit' => 'gr', 'qty' => 60, 'removable' => false], ['sku' => 'BHN-BAKSO', 'unit' => 'pcs', 'qty' => 3, 'removable' => true], ['sku' => 'BHN-PANGSIT', 'unit' => 'pcs', 'qty' => 1, 'removable' => true], ['sku' => 'BHN-SAWI', 'unit' => 'gr', 'qty' => 40, 'removable' => true]]],
            ['sku' => 'MNU-BAKSO', 'category' => 'food', 'name' => 'Bakso Sapi Kuah Kaldu', 'description' => '5 butir bakso sapi halus dengan soun, sawi hijau, dan taburan bawang goreng.', 'fulfillment_type' => 'made_to_order', 'selling_price' => 20000, 'recipes' => [['sku' => 'BHN-BAKSO', 'unit' => 'pcs', 'qty' => 5, 'removable' => false], ['sku' => 'BHN-SOUN', 'unit' => 'gr', 'qty' => 40, 'removable' => true], ['sku' => 'BHN-SAWI', 'unit' => 'gr', 'qty' => 30, 'removable' => true], ['sku' => 'BHN-BWGRG', 'unit' => 'gr', 'qty' => 5, 'removable' => true]]],
            ['sku' => 'MNU-GEPREK', 'category' => 'food', 'name' => 'Nasi Ayam Geprek Sambal Bawang', 'description' => 'Nasi putih pulen dengan ayam fillet krispi geprek sambal bawang pedas.', 'fulfillment_type' => 'made_to_order', 'selling_price' => 22000, 'recipes' => [['sku' => 'BHN-BERAS', 'unit' => 'gr', 'qty' => 120, 'removable' => false], ['sku' => 'BHN-AYAM', 'unit' => 'gr', 'qty' => 110, 'removable' => false], ['sku' => 'BHN-MINYAK', 'unit' => 'ml', 'qty' => 30, 'removable' => false], ['sku' => 'BHN-SAMBAL', 'unit' => 'gr', 'qty' => 30, 'removable' => true], ['sku' => 'BHN-BWGRG', 'unit' => 'gr', 'qty' => 5, 'removable' => true]]],
            ['sku' => 'MNU-NASGOR', 'category' => 'food', 'name' => 'Nasi Goreng Kampung Telur', 'description' => 'Nasi goreng kecap manis dengan suwiran ayam, telur, kol, sawi, dan kerupuk.', 'fulfillment_type' => 'made_to_order', 'selling_price' => 21000, 'recipes' => [['sku' => 'BHN-BERAS', 'unit' => 'gr', 'qty' => 140, 'removable' => false], ['sku' => 'BHN-TELUR', 'unit' => 'pcs', 'qty' => 1, 'removable' => true], ['sku' => 'BHN-AYAM', 'unit' => 'gr', 'qty' => 45, 'removable' => false], ['sku' => 'BHN-KECAP', 'unit' => 'ml', 'qty' => 20, 'removable' => true], ['sku' => 'BHN-MINYAK', 'unit' => 'ml', 'qty' => 20, 'removable' => false], ['sku' => 'BHN-KOL', 'unit' => 'gr', 'qty' => 25, 'removable' => true], ['sku' => 'ADD-KERUPUK', 'unit' => 'pcs', 'qty' => 1, 'removable' => true]]],
            ['sku' => 'MNU-NASGOR-SP', 'category' => 'food', 'name' => 'Nasi Goreng Sapi Lada Hitam', 'description' => 'Nasi goreng spesial dengan irisan daging sapi gurih dan telur mata sapi.', 'fulfillment_type' => 'made_to_order', 'selling_price' => 28000, 'recipes' => [['sku' => 'BHN-BERAS', 'unit' => 'gr', 'qty' => 140, 'removable' => false], ['sku' => 'BHN-SAPI', 'unit' => 'gr', 'qty' => 65, 'removable' => false], ['sku' => 'BHN-TELUR', 'unit' => 'pcs', 'qty' => 1, 'removable' => true], ['sku' => 'BHN-KECAP', 'unit' => 'ml', 'qty' => 15, 'removable' => true], ['sku' => 'BHN-MINYAK', 'unit' => 'ml', 'qty' => 20, 'removable' => false]]],
            ['sku' => 'MNU-SOTO', 'category' => 'food', 'name' => 'Soto Ayam Lamongan + Nasi', 'description' => 'Soto kuah kuning gurih dengan soun, kol, ayam suwir, dan taburan bawang goreng.', 'fulfillment_type' => 'made_to_order', 'selling_price' => 20000, 'recipes' => [['sku' => 'BHN-BERAS', 'unit' => 'gr', 'qty' => 100, 'removable' => false], ['sku' => 'BHN-AYAM', 'unit' => 'gr', 'qty' => 65, 'removable' => false], ['sku' => 'BHN-BUMBU-ST', 'unit' => 'gr', 'qty' => 25, 'removable' => false], ['sku' => 'BHN-SOUN', 'unit' => 'gr', 'qty' => 30, 'removable' => true], ['sku' => 'BHN-KOL', 'unit' => 'gr', 'qty' => 30, 'removable' => true], ['sku' => 'BHN-BWGRG', 'unit' => 'gr', 'qty' => 5, 'removable' => true]]],
            ['sku' => 'MNU-UNGKEP', 'category' => 'batch', 'name' => 'Ayam Ungkep Kuning Siap Saji', 'description' => 'Ayam fillet bumbu kuning rempah dimasak per batch siap saji.', 'fulfillment_type' => 'ready_batch', 'selling_price' => 20000, 'recipes' => [['sku' => 'BHN-AYAM', 'unit' => 'gr', 'qty' => 130, 'removable' => false], ['sku' => 'BHN-BUMBU-ST', 'unit' => 'gr', 'qty' => 15, 'removable' => false], ['sku' => 'BHN-BWGRG', 'unit' => 'gr', 'qty' => 5, 'removable' => true]]],
            ['sku' => 'MNU-RICEBOWL', 'category' => 'batch', 'name' => 'Rice Bowl Ayam Kecap Pedas', 'description' => 'Porsi cepat saji nasi dengan tumisan ayam kecap manis pedas.', 'fulfillment_type' => 'ready_batch', 'selling_price' => 19000, 'recipes' => [['sku' => 'BHN-BERAS', 'unit' => 'gr', 'qty' => 120, 'removable' => false], ['sku' => 'BHN-AYAM', 'unit' => 'gr', 'qty' => 80, 'removable' => false], ['sku' => 'BHN-KECAP', 'unit' => 'ml', 'qty' => 15, 'removable' => true], ['sku' => 'BHN-SAMBAL', 'unit' => 'gr', 'qty' => 10, 'removable' => true]]],
            ['sku' => 'MNU-DIMSUM', 'category' => 'snack', 'name' => 'Dimsum Ayam Jamur (Isi 4)', 'description' => '4 pcs dimsum ayam jamur kukus hangat dengan sambal bawang.', 'fulfillment_type' => 'made_to_order', 'selling_price' => 16000, 'recipes' => [['sku' => 'BHN-DIMSUM', 'unit' => 'pcs', 'qty' => 4, 'removable' => false], ['sku' => 'BHN-SAMBAL', 'unit' => 'gr', 'qty' => 15, 'removable' => true]]],
            ['sku' => 'MNU-PANGSIT-ISI', 'category' => 'snack', 'name' => 'Pangsit Goreng Krispi (Isi 5)', 'description' => '5 pcs pangsit goreng gurih renyah untuk teman makan.', 'fulfillment_type' => 'made_to_order', 'selling_price' => 12000, 'recipes' => [['sku' => 'BHN-PANGSIT', 'unit' => 'pcs', 'qty' => 5, 'removable' => false], ['sku' => 'BHN-SAMBAL', 'unit' => 'gr', 'qty' => 15, 'removable' => true]]],
            ['sku' => 'MNU-KOPSU', 'category' => 'drink', 'name' => 'Es Kopi Susu Gula Aren', 'description' => 'Espresso house blend dipadu susu UHT full cream, gula aren organik, dan es kristal.', 'fulfillment_type' => 'made_to_order', 'selling_price' => 18000, 'recipes' => [['sku' => 'BHN-KOPI', 'unit' => 'gr', 'qty' => 18, 'removable' => false], ['sku' => 'BHN-SUSU', 'unit' => 'ml', 'qty' => 150, 'removable' => false], ['sku' => 'BHN-AREN', 'unit' => 'ml', 'qty' => 25, 'removable' => true], ['sku' => 'BHN-ES', 'unit' => 'gr', 'qty' => 120, 'removable' => true]]],
            ['sku' => 'MNU-AMERICANO', 'category' => 'drink', 'name' => 'Es Americano Classic', 'description' => 'Double shot espresso segar dengan air dingin dan es kristal.', 'fulfillment_type' => 'made_to_order', 'selling_price' => 15000, 'recipes' => [['sku' => 'BHN-KOPI', 'unit' => 'gr', 'qty' => 18, 'removable' => false], ['sku' => 'BHN-ES', 'unit' => 'gr', 'qty' => 140, 'removable' => true]]],
            ['sku' => 'MNU-MATCHA', 'category' => 'drink', 'name' => 'Es Matcha Latte Creamy', 'description' => 'Bubuk matcha Jepang premium dicampur susu UHT segar dan gula aren.', 'fulfillment_type' => 'made_to_order', 'selling_price' => 22000, 'recipes' => [['sku' => 'BHN-MATCHA', 'unit' => 'gr', 'qty' => 12, 'removable' => false], ['sku' => 'BHN-SUSU', 'unit' => 'ml', 'qty' => 160, 'removable' => false], ['sku' => 'BHN-AREN', 'unit' => 'ml', 'qty' => 20, 'removable' => true], ['sku' => 'BHN-ES', 'unit' => 'gr', 'qty' => 120, 'removable' => true]]],
            ['sku' => 'MNU-ESTEH', 'category' => 'drink', 'name' => 'Es Teh Melati Manis', 'description' => 'Seduhan teh melati wangi dengan gula aren dan es batu kristal.', 'fulfillment_type' => 'made_to_order', 'selling_price' => 8000, 'recipes' => [['sku' => 'BHN-TEH', 'unit' => 'gr', 'qty' => 8, 'removable' => false], ['sku' => 'BHN-AREN', 'unit' => 'ml', 'qty' => 20, 'removable' => true], ['sku' => 'BHN-ES', 'unit' => 'gr', 'qty' => 120, 'removable' => true]]],
            ['sku' => 'MNU-LEMONTEA', 'category' => 'drink', 'name' => 'Es Lemon Tea Segar', 'description' => 'Teh melati dingin berpadu dengan perasan sirup lemon segar.', 'fulfillment_type' => 'made_to_order', 'selling_price' => 12000, 'recipes' => [['sku' => 'BHN-TEH', 'unit' => 'gr', 'qty' => 8, 'removable' => false], ['sku' => 'BHN-LEMON', 'unit' => 'ml', 'qty' => 25, 'removable' => true], ['sku' => 'BHN-ES', 'unit' => 'gr', 'qty' => 120, 'removable' => true]]],
            ['sku' => 'MNU-AQUA', 'category' => 'retail', 'name' => 'Air Mineral Botol 600ml', 'description' => 'Air mineral kemasan botol dingin atau suhu ruang.', 'fulfillment_type' => 'direct_retail', 'selling_price' => 5000, 'recipes' => [['sku' => 'RTL-AQUA', 'unit' => 'pcs', 'qty' => 1, 'removable' => false]]],
            ['sku' => 'MNU-TEHKOTAK', 'category' => 'retail', 'name' => 'Teh Kotak 300ml', 'description' => 'Teh kemasan kotak dingin siap minum.', 'fulfillment_type' => 'direct_retail', 'selling_price' => 6000, 'recipes' => [['sku' => 'RTL-TEHBOTOL', 'unit' => 'pcs', 'qty' => 1, 'removable' => false]]],
            ['sku' => 'MNU-ROTI', 'category' => 'retail', 'name' => 'Roti Sobek Cokelat', 'description' => 'Roti manis kemasan isi cokelat.', 'fulfillment_type' => 'direct_retail', 'selling_price' => 10000, 'recipes' => [['sku' => 'RTL-ROTI', 'unit' => 'pcs', 'qty' => 1, 'removable' => false]]],
            ['sku' => 'MNU-KERIPIK', 'category' => 'retail', 'name' => 'Keripik Singkong Balado', 'description' => 'Keripik singkong pedas manis kemasan 100gr.', 'fulfillment_type' => 'direct_retail', 'selling_price' => 12000, 'recipes' => [['sku' => 'RTL-KERIPIK', 'unit' => 'pcs', 'qty' => 1, 'removable' => false]]],
        ];

        $menus = [];
        foreach ($menusSeed as $mData) {
            $menu = Menu::updateOrCreate(
                ['sku' => $mData['sku']],
                [
                    'owner_id' => $owner->id,
                    'category_id' => $categories[$mData['category']]->id,
                    'name' => $mData['name'],
                    'description' => $mData['description'],
                    'fulfillment_type' => $mData['fulfillment_type'],
                    'selling_price' => $mData['selling_price'],
                    'is_active' => true,
                ]
            );

            foreach ($mData['recipes'] as $r) {
                $ing = $ingredients[$r['sku']];
                $unit = $units[$r['unit']];
                $qtyBase = $unitConversion->toBase($ing, $r['qty'], $unit);

                MenuRecipe::updateOrCreate(
                    ['menu_id' => $menu->id, 'ingredient_id' => $ing->id],
                    [
                        'input_unit_id' => $unit->id,
                        'input_quantity' => $r['qty'],
                        'quantity_base' => $qtyBase,
                        'is_removable' => $r['removable'],
                    ]
                );
            }

            $unitConversion->recalculateMenuHpp($menu);
            $menus[$mData['sku']] = $menu->fresh('recipes.ingredient');
        }

        foreach ($booths as $booth) {
            BoothReadyMenu::updateOrCreate(
                ['booth_id' => $booth->id, 'menu_id' => $menus['MNU-UNGKEP']->id],
                ['ready_portions' => rand(10, 22), 'target_ready_portions' => 25]
            );
            BoothReadyMenu::updateOrCreate(
                ['booth_id' => $booth->id, 'menu_id' => $menus['MNU-RICEBOWL']->id],
                ['ready_portions' => rand(8, 18), 'target_ready_portions' => 20]
            );
        }

        // ====================================================================
        // 7. OPERATIONAL NOTES (12 CATATAN + PENGINGAT / ALARM KALENDER)
        // ====================================================================
        $now = Carbon::now();
        $notesSeed = [
            // Alarm jatuh tempo (siap tes stacked floating pop-up di Owner)
            ['booth' => $booths['BOOTH-01']->id, 'category' => 'shopping_list', 'title' => 'Reminder: Order Gas LPG 3kg Booth Kemang', 'content' => 'Stok gas cadangan tinggal 1 tabung. Segera pesan 4 tabung isi ulang sebelum jam makan siang.', 'is_resolved' => false, 'remind_at' => $now->copy()->subMinutes(10), 'is_reminded' => false],
            ['booth' => $booths['BOOTH-02']->id, 'category' => 'supplier_info', 'title' => 'Reminder: Konfirmasi Pengiriman Kopi Tebet', 'content' => 'Hubungi Roastery Nusantara untuk pastikan 10 bks house blend dikirim hari ini.', 'is_resolved' => false, 'remind_at' => $now->copy()->subMinutes(5), 'is_reminded' => false],
            // Alarm hari ini & mendatang (tampil rapi di Kalender Operasional)
            ['booth' => null, 'category' => 'supplier_info', 'title' => 'Order Ayam Fillet Pak Hendra (H-1)', 'content' => 'Pesan minimal 25 kg ayam fillet dada via WA 0812-1111-2222 sebelum jam 17:00 WIB.', 'is_resolved' => false, 'remind_at' => $now->copy()->addHours(3), 'is_reminded' => false],
            ['booth' => $booths['BOOTH-03']->id, 'category' => 'general_ops', 'title' => 'Briefing Evaluasi Shift Akhir Pekan Blok M', 'content' => 'Cek kesiapan stok Mie Ayam Bakso dan Matcha Latte menjelang lonjakan Jumat–Minggu.', 'is_resolved' => false, 'remind_at' => $now->copy()->addDay()->setTime(9, 0), 'is_reminded' => false],
            ['booth' => $booths['BOOTH-04']->id, 'category' => 'general_ops', 'title' => 'Cek Expired Roti & Teh Kotak Cilandak', 'content' => 'Audit tanggal kedaluwarsa etalase retail setiap awal minggu.', 'is_resolved' => false, 'remind_at' => $now->copy()->addDays(2)->setTime(8, 30), 'is_reminded' => false],
            ['booth' => null, 'category' => 'shopping_list', 'title' => 'Restock Kemasan Paper Bowl & Cup 16oz', 'content' => 'Beli 20 selop paper bowl 650ml dan 15 selop cup plastik 16oz untuk stok gudang pusat.', 'is_resolved' => false, 'remind_at' => $now->copy()->addDays(4)->setTime(10, 0), 'is_reminded' => false],
            // Catatan biasa (tanpa alarm)
            ['booth' => null, 'category' => 'supplier_info', 'title' => 'Kontak Supplier Daging Sapi Segar', 'content' => 'Pak Joko Pasar Minggu — WA 0813-4444-7777. Harga Rp125.000/kg, pengantaran subuh jam 05:30.', 'is_resolved' => false, 'remind_at' => null, 'is_reminded' => false],
            ['booth' => $booths['BOOTH-01']->id, 'category' => 'shopping_list', 'title' => 'Daftar Belanja Tisu & Kresek Kemang', 'content' => 'Beli tisu wajah meja 6 pack dan kantong kresek takeaway ukuran 24 & 28.', 'is_resolved' => false, 'remind_at' => null, 'is_reminded' => false],
            ['booth' => $booths['BOOTH-02']->id, 'category' => 'shopping_list', 'title' => 'Kebutuhan Tutup Datar Cup Stasiun Tebet', 'content' => 'Tutup datar cup 16oz sering cepat habis saat jam berangkat kerja.', 'is_resolved' => false, 'remind_at' => null, 'is_reminded' => false],
            ['booth' => null, 'category' => 'recipe_note', 'title' => 'Standar Kalibrasi Es Kopi Susu Gula Aren', 'content' => 'Gunakan 18 gr espresso double shot, 25 ml gula aren, dan 150 ml susu UHT dingin agar rasa manis seimbang.', 'is_resolved' => true, 'remind_at' => null, 'is_reminded' => false],
            ['booth' => null, 'category' => 'recipe_note', 'title' => 'SOP Penyimpanan Daging Sapi & Bakso', 'content' => 'Simpan di chiller suhu 0–4°C maksimal 3 hari. Daging sapi iris harus terpisah dari ayam mentah.', 'is_resolved' => true, 'remind_at' => null, 'is_reminded' => false],
            ['booth' => $booths['BOOTH-03']->id, 'category' => 'general_ops', 'title' => 'Evaluasi Ramai Akhir Pekan Blok M', 'content' => 'Setiap Jumat–Minggu penjualan Mie Ayam Bakso dan Matcha Latte naik 40%. Tambah stok par level sebelum Jumat siang.', 'is_resolved' => false, 'remind_at' => null, 'is_reminded' => false],
        ];

        foreach ($notesSeed as $nData) {
            OperationalNote::updateOrCreate(
                ['owner_id' => $owner->id, 'title' => $nData['title']],
                [
                    'booth_id' => $nData['booth'],
                    'category' => $nData['category'],
                    'content' => $nData['content'],
                    'is_resolved' => $nData['is_resolved'],
                    'remind_at' => $nData['remind_at'],
                    'is_reminded' => $nData['is_reminded'],
                ]
            );
        }

        // ====================================================================
        // 8. HISTORI 30 HARI HINGGA HARI INI (TRANSAKSI, EXPENSE, REKAP)
        // ====================================================================
        if (Transaction::count() === 0) {
            $menuList = array_values($menus);
            $addonCandidates = [
                $ingredients['BHN-TELUR'],
                $ingredients['BHN-SAMBAL'],
                $ingredients['BHN-BAKSO'],
                $ingredients['ADD-KERUPUK'],
                $ingredients['BHN-PANGSIT'],
            ];

            $boothCashierMap = [
                'BOOTH-01' => [$cashiers['siti@warungops.id'], $cashiers['dewi@warungops.id']],
                'BOOTH-02' => [$cashiers['rizky@warungops.id'], $cashiers['siti@warungops.id']],
                'BOOTH-03' => [$cashiers['dewi@warungops.id'], $cashiers['agus@warungops.id']],
                'BOOTH-04' => [$cashiers['agus@warungops.id']],
            ];

            $expenseTemplates = [
                ['cat' => 'ice_water', 'title' => 'Isi ulang es batu kristal', 'min' => 20000, 'max' => 45000],
                ['cat' => 'gas_fuel', 'title' => 'Tukar tabung gas LPG 3kg', 'min' => 22000, 'max' => 44000],
                ['cat' => 'packaging', 'title' => 'Beli kantong kresek & tisu', 'min' => 15000, 'max' => 35000],
                ['cat' => 'emergency_ingredient', 'title' => 'Beli cabai rawit dadakan di pasar', 'min' => 18000, 'max' => 50000],
                ['cat' => 'retribution_other', 'title' => 'Iuran kebersihan & parkir harian', 'min' => 5000, 'max' => 15000],
            ];

            $today = Carbon::today();
            $startDate = $today->copy()->subDays(29)->startOfDay();

            for ($dayOffset = 0; $dayOffset <= 29; $dayOffset++) {
                $currentDay = $startDate->copy()->addDays($dayOffset);
                $isWeekend = in_array($currentDay->isoWeekday(), [6, 7], true);

                foreach ($booths as $code => $booth) {
                    if ($code === 'BOOTH-04' && $currentDay->isoWeekday() === 7) {
                        $recapService->syncDailyRecap($booth, $currentDay);
                        continue;
                    }

                    $boothCashiers = $boothCashierMap[$code];
                    $trxCount = $isWeekend ? rand(6, 10) : rand(3, 6);

                    for ($t = 0; $t < $trxCount; $t++) {
                        $cashier = $boothCashiers[array_rand($boothCashiers)];
                        $timestamp = $currentDay->copy()->setTime(rand(8, 21), rand(0, 59), rand(0, 59));

                        $menu = $menuList[array_rand($menuList)];
                        $qty = rand(1, 3);
                        $useAddon = rand(1, 100) <= 40;
                        $addonIng = $useAddon ? $addonCandidates[array_rand($addonCandidates)] : null;
                        $modUnit = $addonIng
                            ? ($addonIng->sku === 'BHN-SAMBAL' ? $units['gr'] : $units['pcs'])
                            : $units['pcs'];

                        $orderTypes = ['dine_in', 'takeaway', 'online_ojol'];
                        $payMethods = ['cash', 'qris', 'transfer'];

                        $this->seedSampleTransaction(
                            $booth,
                            $cashier,
                            $menu,
                            $qty,
                            $addonIng,
                            $modUnit,
                            $timestamp,
                            'paid',
                            null,
                            $orderTypes[array_rand($orderTypes)],
                            $payMethods[array_rand($payMethods)]
                        );
                    }

                    $expCount = rand(1, 2);
                    for ($e = 0; $e < $expCount; $e++) {
                        $tpl = $expenseTemplates[array_rand($expenseTemplates)];
                        $expTime = $currentDay->copy()->setTime(rand(9, 18), rand(0, 59));
                        BoothExpense::create([
                            'booth_id' => $booth->id,
                            'recorded_by' => $boothCashiers[0]->id,
                            'expense_date' => $currentDay->toDateString(),
                            'category' => $tpl['cat'],
                            'title' => $tpl['title'],
                            'amount' => rand($tpl['min'] / 1000, $tpl['max'] / 1000) * 1000,
                            'receipt_note' => 'Pengeluaran operasional rutin booth '.$code,
                            'created_at' => $expTime,
                            'updated_at' => $expTime,
                        ]);
                    }

                    $recapService->syncDailyRecap($booth, $currentDay);
                }
            }

            // Beberapa Held Bills untuk demo POS
            $this->seedSampleTransaction($booths['BOOTH-01'], $cashiers['siti@warungops.id'], $menus['MNU-MIEAYAM'], 2, $ingredients['BHN-TELUR'], $units['pcs'], now()->subMinutes(20), 'hold_unpaid', 'Meja 04 - Pak Andi', 'dine_in');
            $this->seedSampleTransaction($booths['BOOTH-01'], $cashiers['siti@warungops.id'], $menus['MNU-KOPSU'], 2, null, $units['pcs'], now()->subMinutes(10), 'hold_unpaid', 'Meja 07 - Ibu Rina', 'dine_in');
            $this->seedSampleTransaction($booths['BOOTH-03'], $cashiers['dewi@warungops.id'], $menus['MNU-GEPREK'], 1, $ingredients['BHN-SAMBAL'], $units['gr'], now()->subMinutes(15), 'hold_unpaid', 'Antrean #12 - Dimas', 'takeaway');

            $recapService->syncDailyRecap($booths['BOOTH-01'], $today);
            $recapService->syncDailyRecap($booths['BOOTH-03'], $today);
        }

        // ====================================================================
        // 9. DEMO STOK OPNAME (VARIANCE FISIK VS SISTEM)
        // ====================================================================
        if (BoothStockOpname::count() === 0) {
            $opnameReasons = [
                'Tumpah saat penyiapan jam sibuk',
                'Takaran porsi sedikit berlebih',
                'Susut berat setelah thawing',
            ];

            foreach ([$booths['BOOTH-01'], $booths['BOOTH-02']] as $booth) {
                $demoStocks = BoothStock::with('ingredient')
                    ->where('booth_id', $booth->id)
                    ->where('current_stock_base', '>', 0)
                    ->orderBy('id')
                    ->limit(3)
                    ->get();

                $opnameItems = [];
                foreach ($demoStocks as $i => $bs) {
                    $opnameItems[] = [
                        'ingredient_id' => $bs->ingredient_id,
                        'actual_quantity' => round((float) $bs->current_stock_base * 0.93, 4),
                        'unit_id' => $bs->ingredient->base_unit_id,
                        'reason' => $opnameReasons[$i] ?? 'Selisih pemakaian',
                    ];
                }

                if (! empty($opnameItems)) {
                    app(BoothStockService::class)->recordStockOpname($booth, $owner, $opnameItems, Carbon::today()->toDateString());
                }
            }
        }

        // ====================================================================
        // 10. JADWAL SHIFT KASIR (35 HARI: H-14 s/d H+20) + OVERLAP 30 MENIT
        // ====================================================================
        if (CashierShift::count() === 0) {
            $shiftPool = [
                'BOOTH-01' => [$cashiers['siti@warungops.id'], $cashiers['dewi@warungops.id']],
                'BOOTH-02' => [$cashiers['rizky@warungops.id'], $cashiers['siti@warungops.id']],
                'BOOTH-03' => [$cashiers['dewi@warungops.id'], $cashiers['agus@warungops.id']],
                'BOOTH-04' => [$cashiers['agus@warungops.id']],
            ];

            $shiftStart = Carbon::today()->subDays(14);

            for ($d = 0; $d < 35; $d++) {
                $date = $shiftStart->copy()->addDays($d);
                $dateStr = $date->toDateString();

                foreach ($shiftPool as $code => $assignedCashiers) {
                    $booth = $booths[$code];

                    // BOOTH-04 libur tiap hari Minggu
                    if ($code === 'BOOTH-04' && $date->isoWeekday() === 7) {
                        CashierShift::create([
                            'owner_id' => $owner->id,
                            'booth_id' => $booth->id,
                            'user_id' => $assignedCashiers[0]->id,
                            'shift_date' => $dateStr,
                            'shift_number' => 1,
                            'start_time' => '09:00:00',
                            'end_time' => '17:00:00',
                            'status' => 'off',
                            'original_user_id' => null,
                            'notes' => 'Libur rutin hari Minggu',
                        ]);
                        continue;
                    }

                    // 2 shift dengan handover overlap 30 menit (Shift 1: 08:00-13:30, Shift 2: 13:00-18:30)
                    $count = count($assignedCashiers);
                    $shiftTimes = $count > 1
                        ? [
                            [1, '08:00:00', '13:30:00'],
                            [2, '13:00:00', '18:30:00'],
                        ]
                        : [
                            [1, '09:00:00', '17:00:00'],
                        ];

                    foreach ($shiftTimes as $idx => [$shiftNo, $sTime, $eTime]) {
                        $cashier = $assignedCashiers[($d + $idx) % $count];

                        CashierShift::create([
                            'owner_id' => $owner->id,
                            'booth_id' => $booth->id,
                            'user_id' => $cashier->id,
                            'shift_date' => $dateStr,
                            'shift_number' => $shiftNo,
                            'start_time' => $sTime,
                            'end_time' => $eTime,
                            'status' => 'scheduled',
                            'original_user_id' => null,
                            'notes' => $count > 1 ? 'Overlap serah terima 30 menit' : 'Shift tunggal reguler',
                        ]);
                    }
                }
            }

            // ====================================================================
            // 11. DEMO IZIN TERENCANA, IZIN MENDADAK (TUKAR SHIFT), & LIBUR
            // ====================================================================
            // A. Izin mendadak (swapped) di BOOTH-01 hari ini
            $swapShift = CashierShift::where('booth_id', $booths['BOOTH-01']->id)
                ->where('shift_date', Carbon::today()->toDateString())
                ->where('shift_number', 1)
                ->first();

            if ($swapShift) {
                $originalUserId = $swapShift->user_id;
                $replacement = $originalUserId === $cashiers['siti@warungops.id']->id
                    ? $cashiers['dewi@warungops.id']
                    : $cashiers['siti@warungops.id'];

                $swapShift->update([
                    'original_user_id' => $originalUserId,
                    'user_id' => $replacement->id,
                    'status' => 'swapped',
                    'notes' => 'Tukar shift mendadak karena urusan keluarga',
                ]);

                ShiftLeaveRecord::create([
                    'owner_id' => $owner->id,
                    'cashier_shift_id' => $swapShift->id,
                    'user_id' => $originalUserId,
                    'leave_type' => 'sudden',
                    'reason' => 'Urusan keluarga mendadak pagi hari',
                    'swap_with_user_id' => $replacement->id,
                    'booth_stability_note' => 'Booth aman — digantikan kasir terdaftar di BOOTH-01',
                    'recorded_by' => $owner->id,
                ]);
            }

            // B. Izin terencana (leave) di BOOTH-02 pada H+8
            $plannedShift = CashierShift::where('booth_id', $booths['BOOTH-02']->id)
                ->where('shift_date', Carbon::today()->addDays(8)->toDateString())
                ->where('shift_number', 1)
                ->first();

            if ($plannedShift) {
                $plannedShift->update([
                    'status' => 'leave',
                    'notes' => 'Izin terencana >= H-7 (acara keluarga)',
                ]);

                ShiftLeaveRecord::create([
                    'owner_id' => $owner->id,
                    'cashier_shift_id' => $plannedShift->id,
                    'user_id' => $plannedShift->user_id,
                    'leave_type' => 'planned',
                    'reason' => 'Pengajuan izin acara keluarga (> 7 hari sebelumnya)',
                    'swap_with_user_id' => null,
                    'booth_stability_note' => 'Booth aman — masih ada cadangan kasir aktif di BOOTH-02',
                    'recorded_by' => $owner->id,
                ]);
            }

            // C. Izin mendadak (swapped) di BOOTH-03 pada H+1 (besok)
            $tomorrowSwap = CashierShift::where('booth_id', $booths['BOOTH-03']->id)
                ->where('shift_date', Carbon::today()->addDay()->toDateString())
                ->where('shift_number', 2)
                ->first();

            if ($tomorrowSwap) {
                $origId = $tomorrowSwap->user_id;
                $rep = $origId === $cashiers['dewi@warungops.id']->id
                    ? $cashiers['agus@warungops.id']
                    : $cashiers['dewi@warungops.id'];

                $tomorrowSwap->update([
                    'original_user_id' => $origId,
                    'user_id' => $rep->id,
                    'status' => 'swapped',
                    'notes' => 'Tukar shift besok sore',
                ]);

                ShiftLeaveRecord::create([
                    'owner_id' => $owner->id,
                    'cashier_shift_id' => $tomorrowSwap->id,
                    'user_id' => $origId,
                    'leave_type' => 'sudden',
                    'reason' => 'Kontrol kesehatan mendadak',
                    'swap_with_user_id' => $rep->id,
                    'booth_stability_note' => 'Booth aman — pengganti terdaftar di BOOTH-03',
                    'recorded_by' => $owner->id,
                ]);
            }
        }

        // ====================================================================
        // 12. SYNC 768-DIM VECTORS (AMAN OFFLINE DENGAN FALLBACK ZERO-VECTOR)
        // ====================================================================
        foreach (Ingredient::all() as $ing) {
            $embeddingService->syncModelEmbedding($ing);
        }
        foreach (Menu::all() as $menu) {
            $embeddingService->syncModelEmbedding($menu);
        }
        foreach (OperationalNote::all() as $note) {
            $embeddingService->syncModelEmbedding($note);
        }

        EmbeddingService::$autoSyncEnabled = true;
    }

    protected function seedSampleTransaction(
        Booth $booth,
        User $cashier,
        Menu $menu,
        int $qty,
        ?Ingredient $addonIng,
        Unit $unit,
        Carbon $timestamp,
        string $status,
        ?string $customerName = null,
        string $orderType = 'takeaway',
        string $paymentMethod = 'qris'
    ): void {
        $basePrice = (float) $menu->selling_price;
        $baseHpp = (float) $menu->calculated_hpp;
        $modPrice = $addonIng ? (float) $addonIng->default_addon_price : 0.0;
        $modQtyBase = $addonIng ? ($addonIng->sku === 'BHN-SAMBAL' ? 15.0 : 1.0) : 0.0;
        $modHpp = $addonIng ? round($modQtyBase * (float) $addonIng->avg_cost_per_base_unit, 2) : 0.0;

        $finalPrice = $basePrice + $modPrice;
        $finalHpp = $baseHpp + $modHpp;
        $subtotal = $finalPrice * $qty;
        $totalHpp = $finalHpp * $qty;

        $trx = Transaction::create([
            'invoice_number' => 'TRX-'.$booth->code.'-'.$timestamp->format('Ymd-His').'-'.strtoupper(Str::random(4)),
            'booth_id' => $booth->id,
            'cashier_id' => $cashier->id,
            'customer_name' => $customerName ?: 'Pelanggan Walk-In',
            'table_or_queue_no' => $status === 'hold_unpaid' ? 'M-0'.rand(1, 9) : 'A-'.rand(1, 40),
            'order_type' => $orderType,
            'payment_status' => $status,
            'payment_method' => $status === 'paid' ? $paymentMethod : null,
            'subtotal' => $subtotal,
            'discount_amount' => 0,
            'grand_total' => $subtotal,
            'total_hpp' => $totalHpp,
            'amount_paid' => $status === 'paid' ? $subtotal : 0,
            'change_amount' => 0,
            'bill_printed_count' => $status === 'hold_unpaid' ? 1 : 0,
            'paid_at' => $status === 'paid' ? $timestamp : null,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        $item = TransactionItem::create([
            'transaction_id' => $trx->id,
            'menu_id' => $menu->id,
            'menu_name_snapshot' => $menu->name,
            'quantity' => $qty,
            'base_unit_price' => $basePrice,
            'modifiers_total_price' => $modPrice,
            'final_unit_price' => $finalPrice,
            'final_unit_hpp' => $finalHpp,
            'subtotal' => $subtotal,
            'created_at' => $timestamp,
        ]);

        if ($addonIng) {
            TransactionItemModifier::create([
                'transaction_item_id' => $item->id,
                'ingredient_id' => $addonIng->id,
                'modifier_type' => 'add_on',
                'input_unit_id' => $unit->id,
                'input_quantity' => $modQtyBase,
                'quantity_base_delta' => $modQtyBase,
                'price_delta' => $modPrice,
                'hpp_delta' => $modHpp,
                'created_at' => $timestamp,
            ]);
        }
    }
}