<?php

namespace App\Ai\Tools;

use App\Ai\Tools\Concerns\ResolvesCopilotScope;
use App\Models\BoothExpense;
use App\Services\ReportService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetBoothExpensesTool implements Tool
{
    use ResolvesCopilotScope;

    public function description(): Stringable|string
    {
        return 'Mengambil rincian biaya operasional non-bahan (gas/BBM, kemasan, es & air, bahan darurat, retribusi) per kategori untuk periode & booth tertentu.';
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

        $rows = BoothExpense::with('booth')
            ->whereIn('booth_id', $booths['ids'])
            ->whereBetween('expense_date', [$range['from']->toDateString(), $range['to']->toDateString()])
            ->orderByDesc('amount')
            ->get();

        $byCategory = [];
        foreach (ReportService::EXPENSE_LABELS as $key => $label) {
            $g = $rows->where('category', $key);
            if ($g->isNotEmpty()) {
                $byCategory[] = ['kategori' => $label, 'jumlah_nota' => $g->count(), 'total' => round((float) $g->sum('amount'), 2)];
            }
        }

        return $this->json([
            'periode' => $range['label'],
            'cakupan' => $booths['label'],
            'total_biaya' => round((float) $rows->sum('amount'), 2),
            'per_kategori' => $byCategory,
            'rincian_terbesar' => $rows->take(8)->map(fn (BoothExpense $e): array => [
                'tanggal' => $e->expense_date->toDateString(),
                'booth' => $e->booth?->name,
                'kategori' => ReportService::EXPENSE_LABELS[$e->category] ?? $e->category,
                'keterangan' => $e->title,
                'nominal' => round((float) $e->amount, 2),
            ])->values()->all(),
        ]);
    }
}
