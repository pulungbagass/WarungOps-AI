<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_leave_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('cashier_shift_id')->constrained('cashier_shifts')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->enum('leave_type', ['planned', 'sudden', 'off']);
            $table->string('reason', 255);
            $table->foreignId('swap_with_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('booth_stability_note', 255)->nullable();
            $table->foreignId('recorded_by')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->index(['owner_id', 'cashier_shift_id'], 'idx_leave_owner_shift');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_leave_records');
    }
};
