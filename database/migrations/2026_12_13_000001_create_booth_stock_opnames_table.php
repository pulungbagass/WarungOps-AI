<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booth_stock_opnames', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booth_id')->constrained('booths')->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained('ingredients')->restrictOnDelete();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->date('opname_date');
            $table->decimal('system_stock_base', 15, 4);
            $table->decimal('actual_stock_base', 15, 4);
            // actual - system: negatif = susut/hilang, positif = surplus
            $table->decimal('variance_base', 15, 4);
            $table->decimal('unit_cost_snapshot', 15, 4)->default(0);
            // Bertanda: positif = kerugian (susut), negatif = surplus (mengurangi kerugian)
            $table->decimal('variance_cost', 15, 2)->default(0);
            $table->string('reason', 150)->nullable();
            $table->timestamps();

            $table->index(['booth_id', 'opname_date'], 'idx_opname_booth_date');
            $table->index(['ingredient_id', 'opname_date'], 'idx_opname_ing_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booth_stock_opnames');
    }
};
