<?php

namespace App\Ai\Agents;

use Laravel\Ai\Attributes\Model;
use Laravel\Ai\Attributes\Provider;
use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Promptable;

#[Provider(Lab::Gemini)]
#[Model('gemini-3-flash-preview')]
#[Timeout(45)]
class DailyBriefingAgent implements Agent
{
    use Promptable;

    public function instructions(): string
    {
        return <<<'TEXT'
Anda adalah Chief Financial & Operations Copilot untuk UMKM F&B dan Retail di Indonesia (WarungOps AI).
Berikan ringkasan eksekutif harian dalam Bahasa Indonesia yang natural, tajam, dan langsung actionable dalam format Markdown.
Wajib mencakup:
1. Ringkasan Laba Bersih setelah HPP, Biaya Operasional Booth, dan Selisih Stok Fisik (susut hasil stok opname).
2. Menu dengan Margin & Penjualan Terbaik.
3. Tren Modifier (`Add-On +` dan `Less-On -`) untuk evaluasi resep/harga.
4. Analisis Selisih Stok (stok opname): bahan penyumbang kerugian terbesar, alasan yang dicatat, dan saran pencegahan (takaran, penyimpanan, SOP).
5. Peringatan Stok Kritis (Gudang Utama & Booth) beserta langkah cepat.
Jangan mengarang angka; gunakan hanya angka dari data JSON yang diberikan.
TEXT;
    }
}
