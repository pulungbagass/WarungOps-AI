<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Salinan PIN POS terenkripsi (Crypt/APP_KEY) KHUSUS agar Owner dapat menampilkan & menyalin PIN kasirnya sendiri.
 * Verifikasi PIN saat login/ganti kasir TETAP memakai kolom `pin_code` (bcrypt hash) — tidak berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('pin_encrypted')->nullable()->after('pin_code');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('pin_encrypted');
        });
    }
};
