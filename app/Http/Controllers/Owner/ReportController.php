<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Booth;
use App\Services\ReportService;
use App\Support\SimpleXlsxWriter as X;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class ReportController extends Controller
{
    public function __construct(
        protected ReportService $reports
    ) {}

    /**
     * Ekspor PDF: memakai barryvdh/laravel-dompdf bila terpasang; jika tidak,
     * tampilkan halaman laporan A4 siap cetak dengan dialog "Simpan sebagai PDF" otomatis.
     */
    public function pdf(Request $request): SymfonyResponse|\Illuminate\Contracts\View\View
    {
        $report = $this->buildReport($request);
        $filename = 'laporan-warungops-'.$report['from'].'_'.$report['to'].'.pdf';

        $dompdf = 'Barryvdh\\DomPDF\\Facade\\Pdf';
        if (class_exists($dompdf)) {
            return $dompdf::loadView('owner.reports.executive', ['report' => $report, 'autoPrint' => false])
                ->setPaper('a4', 'portrait')
                ->download($filename);
        }

        return view('owner.reports.executive', ['report' => $report, 'autoPrint' => true]);
    }

    public function excel(Request $request): BinaryFileResponse
    {
        $r = $this->buildReport($request);
        $t = $r['totals'];

        $money = fn (float $v): array => ['v' => $v, 's' => X::S_MONEY];
        $head = fn (array $cols): array => array_map(fn ($c): array => ['v' => $c, 's' => X::S_HEADER], $cols);

        // Sheet 1 — Ringkasan & rincian per booth
        $summary = [
            [['v' => 'Laporan Eksekutif WarungOps AI', 's' => X::S_TITLE]],
            [['v' => 'Cakupan', 's' => X::S_BOLD], $r['scope']],
            [['v' => 'Periode', 's' => X::S_BOLD], $r['period_label']],
            [['v' => 'Dibuat', 's' => X::S_BOLD], $r['generated_at']],
            [],
            $head(['Indikator', 'Nilai']),
            ['Jumlah Transaksi Lunas', ['v' => (int) $t['transactions'], 's' => X::S_NUMBER]],
            ['Hari Operasional Aktif', ['v' => (int) $t['active_days'], 's' => X::S_NUMBER]],
            ['Omzet Bruto', $money($t['revenue'])],
            ['Modal Bahan (HPP)', $money($t['hpp'])],
            ['Laba Kotor', $money($t['gross_profit'])],
            ['Biaya Operasional', $money($t['expense'])],
            ['Selisih Stok Fisik (Susut)', $money($t['variance'])],
            [['v' => 'Laba Bersih', 's' => X::S_BOLD], ['v' => $t['net_profit'], 's' => X::S_MONEY_BOLD]],
            ['Margin Laba Bersih', ['v' => $t['net_margin_pct'] / 100, 's' => X::S_PERCENT]],
            ['Rata-rata Nilai Transaksi', $money((float) $t['avg_ticket'])],
            [],
            [['v' => 'Rincian per Booth', 's' => X::S_BOLD]],
            $head(['Kode', 'Booth', 'Transaksi', 'Omzet', 'HPP', 'Biaya Operasional', 'Selisih Stok', 'Laba Bersih']),
        ];
        foreach ($r['booths'] as $b) {
            $summary[] = [$b['code'], $b['name'], ['v' => $b['transactions'], 's' => X::S_NUMBER], $money($b['revenue']), $money($b['hpp']), $money($b['expense']), $money($b['variance']), $money($b['net_profit'])];
        }

        // Sheet 2 — Harian
        $daily = [$head(['Tanggal', 'Hari', 'Transaksi', 'Omzet', 'HPP', 'Biaya Operasional', 'Selisih Stok', 'Laba Bersih', 'Status'])];
        foreach ($r['days'] as $d) {
            $daily[] = [$d['date_label'], $d['day_name'], ['v' => $d['transactions'], 's' => X::S_NUMBER], $money($d['revenue']), $money($d['hpp']), $money($d['expense']), $money($d['variance']), $money($d['net_profit']), $d['is_holiday'] ? 'Libur / Tidak ada penjualan' : 'Aktif'];
        }
        $daily[] = [['v' => 'TOTAL', 's' => X::S_BOLD], '', ['v' => (int) $t['transactions'], 's' => X::S_NUMBER], ['v' => $t['revenue'], 's' => X::S_MONEY_BOLD], ['v' => $t['hpp'], 's' => X::S_MONEY_BOLD], ['v' => $t['expense'], 's' => X::S_MONEY_BOLD], ['v' => $t['variance'], 's' => X::S_MONEY_BOLD], ['v' => $t['net_profit'], 's' => X::S_MONEY_BOLD]];

        // Sheet 3 — Menu terlaris
        $menus = [$head(['#', 'Menu', 'Terjual (porsi)', 'Omzet', 'Margin Kotor'])];
        foreach ($r['top_menus'] as $i => $m) {
            $menus[] = [['v' => $i + 1, 's' => X::S_NUMBER], $m['menu_name'], ['v' => $m['qty_sold'], 's' => X::S_NUMBER], $money($m['revenue']), $money($m['gross_margin'])];
        }

        // Sheet 4 — Biaya operasional
        $exp = [$head(['Kategori', 'Jumlah Nota', 'Total'])];
        foreach ($r['expense_by_category'] as $e) {
            $exp[] = [$e['category'], ['v' => $e['count'], 's' => X::S_NUMBER], $money($e['amount'])];
        }
        $exp[] = [];
        $exp[] = $head(['Tanggal', 'Booth', 'Kategori', 'Keterangan', 'Nominal']);
        foreach ($r['expense_details'] as $e) {
            $exp[] = [$e['date'], $e['booth'], $e['category'], $e['title'], $money($e['amount'])];
        }

        // Sheet 5 — Selisih stok
        $var = [$head(['Tanggal', 'Booth', 'Bahan', 'Selisih (satuan dasar)', 'Satuan', 'Dampak Biaya', 'Alasan'])];
        foreach ($r['variance_rows'] as $v) {
            $var[] = [$v['date'], $v['booth'], $v['ingredient'], ['v' => $v['variance_base'], 's' => X::S_NUMBER], $v['unit'], $money($v['variance_cost']), $v['reason']];
        }
        $var[] = [['v' => 'Dampak biaya positif = susut/kerugian; negatif = surplus.', 's' => X::S_MUTED]];

        $writer = (new X)
            ->addSheet('Ringkasan', $summary, [30, 28, 12, 18, 18, 20, 16, 18])
            ->addSheet('Harian', $daily, [16, 12, 12, 18, 18, 20, 16, 18, 28])
            ->addSheet('Menu Terlaris', $menus, [6, 36, 16, 18, 18])
            ->addSheet('Biaya Operasional', $exp, [24, 14, 22, 36, 18])
            ->addSheet('Selisih Stok', $var, [16, 12, 30, 22, 10, 18, 28]);

        $tmp = tempnam(sys_get_temp_dir(), 'wops_');
        $writer->save($tmp);

        return response()->download(
            $tmp,
            'laporan-warungops-'.$r['from'].'_'.$r['to'].'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        )->deleteFileAfterSend(true);
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildReport(Request $request): array
    {
        $owner = $request->user();
        $boothId = $request->query('booth_id') ? (int) $request->query('booth_id') : null;

        if ($boothId) {
            Booth::where('owner_id', $owner->id)->findOrFail($boothId);
        }

        $range = $this->reports->resolveRange(
            $request->query('range') ? (string) $request->query('range') : null,
            $request->query('week') ? (int) $request->query('week') : null
        );

        return $this->reports->buildReport(
            $owner->effectiveOwnerId(),
            $boothId,
            $range['from'],
            $range['to'],
            $range['label'],
            (string) $owner->name
        );
    }
}
