<?php

namespace App\Ai\Tools;

use App\Ai\Tools\Concerns\ResolvesCopilotScope;
use App\Models\DailyBoothRecap;
use App\Models\Transaction;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetSalesAndProfitSummaryTool implements Tool
{
    use ResolvesCopilotScope;

    public function description(): Stringable|string
    {
        return 'Mengambil ringkasan omzet, HPP, biaya operasional, selisih stok fisik, laba bersih, dan jumlah transaksi dari database untuk periode & booth tertentu.';
    }

    public function schema(JsonSchema $schema): array
    {
        return $this->periodSchemaFields($schema);
    }

    public function handle(Request $request): Stringable|string
    {
        $range = $this->resolvePeriod($this->arg($request, 'period'), $this->arg($request, 'date'));
        $booths = $this->resolveBooths(
            $this->arg($request, 'booth_id') ? (int) $this->arg($request, 'booth_id') : null,
            $this->arg($request, 'booth_name')
        );

        if ($booths['error']) {
            return $this->json(['error' => $booths['error']]);
        }
        if (empty($booths['ids'])) {
            return $this->json(['error' => 'Owner belum memiliki booth.']);
        }

        $from = $range['from']->toDateString();
        $to = $range['to']->toDateString();

        $recaps = DailyBoothRecap::with('booth')
            ->whereIn('booth_id', $booths['ids'])
            ->whereBetween('recap_date', [$from, $to])
            ->get();

        $perBooth = $recaps->groupBy('booth_id')->map(fn ($g): array => [
            'booth' => $g->first()->booth?->name,
            'transaksi_lunas' => (int) $g->sum('total_transactions'),
            'omzet' => round((float) $g->sum('total_revenue'), 2),
            'hpp' => round((float) $g->sum('total_hpp_used'), 2),
            'biaya_operasional' => round((float) $g->sum('total_operational_expense'), 2),
            'selisih_stok_fisik' => round((float) $g->sum('stock_variance_cost'), 2),
            'laba_bersih' => round((float) $g->sum('net_profit'), 2),
        ])->values()->all();

        $holdCount = Transaction::whereIn('booth_id', $booths['ids'])
            ->where('payment_status', 'hold_unpaid')
            ->whereBetween(\Illuminate\Support\Facades\DB::raw('DATE(created_at)'), [$from, $to])
            ->count();

        $voidCount = Transaction::whereIn('booth_id', $booths['ids'])
            ->where('payment_status', 'voided')
            ->whereBetween(\Illuminate\Support\Facades\DB::raw('DATE(created_at)'), [$from, $to])
            ->count();

        return $this->json([
            'periode' => $range['label'],
            'cakupan' => $booths['label'],
            'total' => [
                'transaksi_lunas' => (int) $recaps->sum('total_transactions'),
                'omzet' => round((float) $recaps->sum('total_revenue'), 2),
                'hpp' => round((float) $recaps->sum('total_hpp_used'), 2),
                'biaya_operasional' => round((float) $recaps->sum('total_operational_expense'), 2),
                'selisih_stok_fisik' => round((float) $recaps->sum('stock_variance_cost'), 2),
                'laba_bersih' => round((float) $recaps->sum('net_profit'), 2),
            ],
            'tagihan_tertahan_pada_periode' => $holdCount,
            'transaksi_void_pada_periode' => $voidCount,
            'per_booth' => $perBooth,
            'catatan' => 'Laba bersih = omzet − HPP − biaya operasional − selisih stok fisik. Nilai dalam Rupiah.',
        ]);
    }
}
