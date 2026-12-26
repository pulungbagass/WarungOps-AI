<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operational_notes', function (Blueprint $table) {
            $table->dateTime('remind_at')->nullable()->after('is_resolved');
            $table->boolean('is_reminded')->default(false)->after('remind_at');

            $table->index(['owner_id', 'is_reminded', 'is_resolved', 'remind_at'], 'idx_notes_due_alarms');
        });
    }

    public function down(): void
    {
        Schema::table('operational_notes', function (Blueprint $table) {
            $table->dropIndex('idx_notes_due_alarms');
            $table->dropColumn(['remind_at', 'is_reminded']);
        });
    }
};
