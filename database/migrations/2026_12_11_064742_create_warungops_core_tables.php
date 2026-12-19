<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ====================================================================
        // 1. AUTHENTICATION, RBAC & MULTI-BOOTH ASSIGNMENTS
        // ====================================================================

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50)->unique(); // 'owner', 'cashier'
            $table->string('display_name', 100);
            $table->json('permissions')->nullable();
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id')->constrained('roles')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 150);
            $table->string('email', 150)->unique();
            $table->string('phone', 30)->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('pin_code')->nullable(); // PIN 6-digit switch kasir cepat di POS
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['role_id', 'is_active'], 'idx_users_role_active');
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email', 150)->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index('idx_sessions_user_id');
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index('idx_sessions_last_activity');
        });

        Schema::create('booths', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('code', 30)->unique();
            $table->string('name', 150);
            $table->enum('business_mode', ['fnb_kitchen', 'retail_kelontong', 'hybrid'])->default('fnb_kitchen');
            $table->text('address')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['owner_id', 'is_active'], 'idx_booths_owner_active');
        });

        Schema::create('user_booth_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('booth_id')->constrained('booths')->cascadeOnDelete();
            $table->boolean('can_restock')->default(true);
            $table->boolean('can_record_expense')->default(true);
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['user_id', 'booth_id'], 'uq_user_booth');
        });

        // ====================================================================
        // 2. MULTI-UNIT & CENTRAL WAREHOUSE (1 GUDANG UTAMA TERPUSAT)
        // ====================================================================

        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50); // Kilogram, Gram, Ons, Bungkus, Mililiter, Pcs
            $table->string('symbol', 20)->unique(); // kg, gr, ons, bks, ml, pcs
            $table->enum('category', ['weight', 'volume', 'unit']);
            $table->decimal('base_multiplier', 15, 6);
            $table->boolean('is_base_unit')->default(false);
            $table->timestamps();
        });

        Schema::create('ingredients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('sku', 50)->unique();
            $table->string('name', 150);
            $table->enum('item_type', ['raw_material', 'retail_goods', 'addon_item'])->default('raw_material');
            $table->text('description')->nullable();
            $table->foreignId('base_unit_id')->constrained('units');
            $table->foreignId('display_unit_id')->constrained('units');
            $table->decimal('warehouse_stock_base', 15, 4)->default(0.0000);
            $table->decimal('min_warehouse_alert', 15, 4)->default(0.0000);
            $table->decimal('avg_cost_per_base_unit', 15, 4)->default(0.0000);
            $table->decimal('default_addon_price', 15, 2)->default(0.00);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['owner_id', 'name'], 'idx_ing_owner_name');
            $table->index('item_type', 'idx_ing_type');
            if (DB::connection()->getDriverName() !== 'sqlite') {
                $table->fullText(['name', 'description'], 'ft_ing_name_desc');
            }
        });

        $this->addEmbeddingColumn('ingredients', 'default_addon_price', 'idx_ing_embedding');

        Schema::create('ingredient_unit_conversions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ingredient_id')->constrained('ingredients')->cascadeOnDelete();
            $table->foreignId('from_unit_id')->constrained('units')->cascadeOnDelete();
            $table->decimal('conversion_factor', 15, 4);
            $table->timestamps();

            $table->unique(['ingredient_id', 'from_unit_id'], 'uq_ingredient_unit');
        });

        Schema::create('warehouse_stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ingredient_id')->constrained('ingredients')->restrictOnDelete();
            $table->foreignId('booth_id')->nullable()->constrained('booths')->nullOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->enum('type', [
                'purchase_in',
                'booth_auto_restock',
                'booth_manual_restock',
                'booth_return',
                'adjustment',
                'waste',
            ]);
            $table->decimal('quantity_base', 15, 4);
            $table->decimal('unit_cost', 15, 2)->nullable();
            $table->string('reference_note')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['ingredient_id', 'created_at'], 'idx_wsm_ing_created');
            $table->index('booth_id', 'idx_wsm_booth');
        });

        // ====================================================================
        // 3. MENUS, BILL OF MATERIALS (RESEP) & PERSISTENT BOOTH INVENTORY
        // ====================================================================

        Schema::create('menu_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('slug', 120)->unique();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('menus', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('menu_categories')->nullOnDelete();
            $table->string('sku', 50)->unique();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->enum('fulfillment_type', ['made_to_order', 'ready_batch', 'direct_retail'])->default('made_to_order');
            $table->decimal('selling_price', 15, 2);
            $table->decimal('calculated_hpp', 15, 2)->default(0.00);
            $table->string('image_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['owner_id', 'is_active'], 'idx_menus_owner_active');
            $table->index('category_id', 'idx_menus_category');
            if (DB::connection()->getDriverName() !== 'sqlite') {
                $table->fullText(['name', 'description'], 'ft_menus_name_desc');
            }
        });

        $this->addEmbeddingColumn('menus', 'is_active', 'idx_menus_embedding');

        Schema::create('menu_recipes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('menu_id')->constrained('menus')->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained('ingredients')->restrictOnDelete();
            $table->foreignId('input_unit_id')->constrained('units');
            $table->decimal('input_quantity', 15, 4);
            $table->decimal('quantity_base', 15, 4);
            $table->boolean('is_removable')->default(true); // Boleh di-Less-On (-)
            $table->timestamps();

            $table->unique(['menu_id', 'ingredient_id'], 'uq_menu_ingredient');
        });

        Schema::create('booth_stocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booth_id')->constrained('booths')->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained('ingredients')->restrictOnDelete();
            $table->decimal('current_stock_base', 15, 4)->default(0.0000);
            $table->decimal('target_par_level_base', 15, 4)->default(0.0000);
            $table->decimal('ai_suggested_par_base', 15, 4)->nullable();
            $table->timestamp('last_restocked_at')->nullable();
            $table->timestamps();

            $table->unique(['booth_id', 'ingredient_id'], 'uq_booth_ingredient');
            $table->index(['booth_id', 'current_stock_base'], 'idx_bs_booth_stock');
        });

        Schema::create('booth_ready_menus', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booth_id')->constrained('booths')->cascadeOnDelete();
            $table->foreignId('menu_id')->constrained('menus')->cascadeOnDelete();
            $table->integer('ready_portions')->default(0);
            $table->integer('target_ready_portions')->default(0);
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->unique(['booth_id', 'menu_id'], 'uq_booth_ready_menu');
        });

        // ====================================================================
        // 4. POS TRANSACTIONS, ADD-ON / LESS-ON MODIFIERS & HOLD BILLS
        // ====================================================================

        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_number', 50)->unique();
            $table->foreignId('booth_id')->constrained('booths');
            $table->foreignId('cashier_id')->constrained('users');
            $table->string('customer_name', 100)->nullable();
            $table->string('table_or_queue_no', 30)->nullable();
            $table->enum('order_type', ['dine_in', 'takeaway', 'online_ojol'])->default('takeaway');
            $table->enum('payment_status', ['hold_unpaid', 'paid', 'voided'])->default('paid');
            $table->enum('payment_method', ['cash', 'qris', 'transfer'])->nullable();
            $table->decimal('subtotal', 15, 2)->default(0.00);
            $table->decimal('discount_amount', 15, 2)->default(0.00);
            $table->decimal('grand_total', 15, 2)->default(0.00);
            $table->decimal('total_hpp', 15, 2)->default(0.00);
            $table->decimal('amount_paid', 15, 2)->default(0.00);
            $table->decimal('change_amount', 15, 2)->default(0.00);
            $table->unsignedInteger('bill_printed_count')->default(0);
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['booth_id', 'payment_status', 'created_at'], 'idx_trx_booth_status_date');
            $table->index('cashier_id', 'idx_trx_cashier');
        });

        Schema::create('transaction_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->constrained('transactions')->cascadeOnDelete();
            $table->foreignId('menu_id')->constrained('menus')->restrictOnDelete();
            $table->string('menu_name_snapshot', 150);
            $table->unsignedInteger('quantity');
            $table->decimal('base_unit_price', 15, 2);
            $table->decimal('modifiers_total_price', 15, 2)->default(0.00);
            $table->decimal('final_unit_price', 15, 2);
            $table->decimal('final_unit_hpp', 15, 2);
            $table->decimal('subtotal', 15, 2);
            $table->string('notes')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('transaction_id', 'idx_ti_trx');
        });

        Schema::create('transaction_item_modifiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_item_id')->constrained('transaction_items')->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained('ingredients')->restrictOnDelete();
            $table->enum('modifier_type', ['add_on', 'less_on']);
            $table->foreignId('input_unit_id')->constrained('units');
            $table->decimal('input_quantity', 15, 4);
            $table->decimal('quantity_base_delta', 15, 4);
            $table->decimal('price_delta', 15, 2)->default(0.00);
            $table->decimal('hpp_delta', 15, 2)->default(0.00);
            $table->timestamp('created_at')->useCurrent();

            $table->index('transaction_item_id', 'idx_tim_item');
        });

        // ====================================================================
        // 5. BACK-OFFICE BOOTH EXPENSES & SENIN-MINGGU RECAPS
        // ====================================================================

        Schema::create('booth_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booth_id')->constrained('booths')->cascadeOnDelete();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->date('expense_date');
            $table->enum('category', [
                'gas_fuel',
                'packaging',
                'ice_water',
                'emergency_ingredient',
                'retribution_other',
            ]);
            $table->string('title', 150);
            $table->decimal('amount', 15, 2);
            $table->text('receipt_note')->nullable();
            $table->timestamps();

            $table->index(['booth_id', 'expense_date'], 'idx_exp_booth_date');
        });

        Schema::create('daily_booth_recaps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booth_id')->constrained('booths')->cascadeOnDelete();
            $table->date('recap_date');
            $table->integer('iso_year_week'); // Format YYYYWW (e.g. 202650)
            $table->unsignedTinyInteger('day_of_week'); // 1=Senin s.d. 7=Minggu
            $table->boolean('is_holiday')->default(true);
            $table->unsignedInteger('total_transactions')->default(0);
            $table->decimal('total_revenue', 15, 2)->default(0.00);
            $table->decimal('total_hpp_used', 15, 2)->default(0.00);
            $table->decimal('total_operational_expense', 15, 2)->default(0.00);
            $table->decimal('net_profit', 15, 2)->default(0.00);
            $table->decimal('stock_variance_cost', 15, 2)->default(0.00);
            $table->timestamps();

            $table->unique(['booth_id', 'recap_date'], 'uq_booth_recap_date');
            $table->index(['booth_id', 'iso_year_week', 'day_of_week'], 'idx_recap_weekly');
        });

        // ====================================================================
        // 6. OWNER SEMANTIC NOTES & GEMINI AI BRIEFINGS
        // ====================================================================

        Schema::create('operational_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('booth_id')->nullable()->constrained('booths')->nullOnDelete();
            $table->enum('category', ['shopping_list', 'supplier_info', 'recipe_note', 'general_ops'])->default('general_ops');
            $table->string('title', 150);
            $table->text('content');
            $table->boolean('is_resolved')->default(false);
            $table->timestamps();

            $table->index(['owner_id', 'is_resolved'], 'idx_notes_owner_resolved');
            if (DB::connection()->getDriverName() !== 'sqlite') {
                $table->fullText(['title', 'content'], 'ft_notes_title_content');
            }
        });

        $this->addEmbeddingColumn('operational_notes', 'is_resolved', 'idx_notes_embedding');

        Schema::create('ai_daily_briefings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booth_id')->nullable()->constrained('booths')->cascadeOnDelete();
            $table->date('recap_date');
            $table->longText('summary_markdown');
            $table->json('restock_recommendations_json')->nullable();
            $table->string('model_used', 50)->default('gemini-3-flash-preview');
            $table->timestamps();

            $table->unique(['booth_id', 'recap_date'], 'uq_ai_booth_date');
        });
    }

    /** Add MariaDB's native vector type when available, otherwise portable text storage. */
    private function addEmbeddingColumn(string $table, string $after, string $index): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'mariadb') {
            DB::statement("ALTER TABLE `{$table}` ADD COLUMN `embedding` VECTOR(768) NOT NULL AFTER `{$after}`");
            DB::statement("ALTER TABLE `{$table}` ADD VECTOR INDEX `{$index}` (`embedding`) M=16 DISTANCE=cosine");
            return;
        }

        Schema::table($table, function (Blueprint $blueprint): void {
            $blueprint->longText('embedding')->nullable();
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();

        $tables = [
            'ai_daily_briefings',
            'operational_notes',
            'daily_booth_recaps',
            'booth_expenses',
            'transaction_item_modifiers',
            'transaction_items',
            'transactions',
            'booth_ready_menus',
            'booth_stocks',
            'menu_recipes',
            'menus',
            'menu_categories',
            'warehouse_stock_movements',
            'ingredient_unit_conversions',
            'ingredients',
            'units',
            'user_booth_assignments',
            'booths',
            'sessions',
            'password_reset_tokens',
            'users',
            'roles',
        ];

        foreach ($tables as $table) {
            Schema::dropIfExists($table);
        }

        Schema::enableForeignKeyConstraints();
    }
};