<?php

namespace App\Ai\Tools\Concerns;

use App\Models\Booth;
use Carbon\Carbon;
use Laravel\Ai\Tools\Request;
use Throwable;

/**
 * Helper bersama untuk tool Copilot: seluruh tool read-only & selalu terikat ke owner_id (tenant).
 */
trait ResolvesCopilotScope
{
    public function __construct(protected int $ownerId) {}

    /**
     * @return array{from: Carbon, to: Carbon, label: string}
     */
    protected function resolvePeriod(?string $period, ?string $date = null): array
    {
        $today = now()->startOfDay();

        if ($date && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            try {
                $d = Carbon::createFromFormat('Y-m-d', $date)->startOfDay();

                return ['from' => $d, 'to' => $d->copy(), 'label' => $d->translatedFormat('d F Y')];
            } catch (Throwable) {
                // jatuh ke default di bawah
            }
        }

        return match ($period) {
            'yesterday' => ['from' => $today->copy()->subDay(), 'to' => $today->copy()->subDay(), 'label' => 'Kemarin ('.$today->copy()->subDay()->translatedFormat('d F Y').')'],
            'this_week' => ['from' => $today->copy()->startOfWeek(), 'to' => $today->copy()->startOfWeek()->addDays(6), 'label' => 'Minggu ini ('.$today->copy()->startOfWeek()->translatedFormat('d M').' – '.$today->copy()->startOfWeek()->addDays(6)->translatedFormat('d M Y').')'],
            'last_7_days' => ['from' => $today->copy()->subDays(6), 'to' => $today, 'label' => '7 hari terakhir ('.$today->copy()->subDays(6)->translatedFormat('d M').' – '.$today->translatedFormat('d M Y').')'],
            default => ['from' => $today, 'to' => $today->copy(), 'label' => 'Hari ini ('.$today->translatedFormat('d F Y').')'],
        };
    }

    /**
     * @return array{ids: array<int, int>, label: string, error: string|null}
     */
    protected function resolveBooths(?int $boothId, ?string $boothName): array
    {
        $query = Booth::where('owner_id', $this->ownerId);

        if ($boothId) {
            $query->where('id', $boothId);
        } elseif (filled($boothName)) {
            $needle = str_replace(['%', '_'], ['\\%', '\\_'], trim((string) $boothName));
            $query->where(function ($q) use ($needle): void {
                $q->where('name', 'like', "%{$needle}%")->orWhere('code', 'like', "%{$needle}%");
            });
        }

        $booths = $query->orderBy('code')->get(['id', 'name', 'code']);

        if (($boothId || filled($boothName)) && $booths->isEmpty()) {
            $known = Booth::where('owner_id', $this->ownerId)->pluck('name')->implode(', ');

            return ['ids' => [], 'label' => '', 'error' => "Booth tidak ditemukan. Booth yang tersedia: {$known}."];
        }

        return [
            'ids' => $booths->pluck('id')->map(fn ($i): int => (int) $i)->all(),
            'label' => ($boothId || filled($boothName)) ? $booths->pluck('name')->implode(', ') : 'Semua Booth',
            'error' => null,
        ];
    }

    protected function arg(Request $request, string $key): mixed
    {
        try {
            return $request[$key] ?? null;
        } catch (Throwable) {
            return null;
        }
    }

    protected function json(array $payload): string
    {
        return (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }

    protected function periodSchemaFields(\Illuminate\Contracts\JsonSchema\JsonSchema $schema): array
    {
        return [
            'period' => $schema->string()
                ->enum(['today', 'yesterday', 'this_week', 'last_7_days'])
                ->description('Periode relatif. Default: today. Diabaikan bila "date" diisi.'),
            'date' => $schema->string()->description('Tanggal spesifik format YYYY-MM-DD (opsional).'),
            'booth_id' => $schema->integer()->description('ID booth (opsional). Kosongkan untuk semua booth.'),
            'booth_name' => $schema->string()->description('Nama atau kode booth, mis. "Kemang" atau "BOOTH-01" (opsional).'),
        ];
    }
}
