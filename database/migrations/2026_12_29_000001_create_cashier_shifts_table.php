<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cashier_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('booth_id')->constrained('booths')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('shift_date');
            $table->unsignedTinyInteger('shift_number')->default(1);
            $table->time('start_time');
            $table->time('end_time');
            $table->enum('status', ['scheduled', 'off', 'leave', 'swapped'])->default('scheduled');
            $table->foreignId('original_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['owner_id', 'shift_date'], 'idx_shifts_owner_date');
            $table->index(['booth_id', 'shift_date'], 'idx_shifts_booth_date');
            $table->index(['user_id', 'shift_date'], 'idx_shifts_user_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cashier_shifts');
    }
};
