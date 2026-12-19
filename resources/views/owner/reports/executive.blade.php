@php
    $rp = fn ($v) => 'Rp '.number_format((float) $v, 0, ',', '.');
    $t = $report['totals'];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Eksekutif WarungOps AI — {{ $report['period_label'] }}</title>
    <style>
        @page { size: A4 portrait; margin: 14mm 12mm; }
        * { box-sizing: border-box; }
        body { font-family: DejaVu Sans, Helvetica, Arial, sans-serif; font-size: 10.5px; color: #0f172a; margin: 0; }
        h1 { font-size: 18px; margin: 0 0 2px; color: #064e3b; }
        h2 { font-size: 12.5px; margin: 18px 0 6px; padding-bottom: 3px; border-bottom: 2px solid #047857; color: #064e3b; }
        .muted { color: #64748b; }
        .meta td { padding: 1px 8px 1px 0; vertical-align: top; }
        table.grid { width: 100%; border-collapse: collapse; }
        table.grid th { background: #047857; color: #fff; text-align: left; padding: 5px 6px; font-size: 9.5px; }
        table.grid td { padding: 4px 6px; border-bottom: 1px solid #e2e8f0; }
        table.grid tr.total td { font-weight: bold; background: #ecfdf5; border-top: 2px solid #047857; }
        .r { text-align: right; white-space: nowrap; }
        .neg { color: #be123c; }
        .pos { color: #047857; }
        table.kpi { width: 100%; border-collapse: separate; border-spacing: 5px; margin: 0 -5px; }
        table.kpi td { border: 1px solid #cbd5e1; border-radius: 6px; padding: 7px 8px; width: 25%; vertical-align: top; }
        .kpi .lbl { font-size: 8.5px; text-transform: uppercase; letter-spacing: .5px; color: #64748b; }
        .kpi .val { font-size: 13px; font-weight: bold; margin-top: 2px; }
        .kpi td.hi { background: #ecfdf5; border-color: #6ee7b7; }
        .toolbar { padding: 10px 14px; background: #0f172a; color: #fff; font-family: Arial, sans-serif; font-size: 13px; display: flex; gap: 10px; align-items: center; justify-content: space-between; }
        .toolbar button, .toolbar a { background: #10b981; color: #fff; border: 0; border-radius: 8px; padding: 7px 14px; font-weight: bold; cursor: pointer; text-decoration: none; font-size: 13px; }
        .toolbar a.ghost { background: transparent; border: 1px solid #475569; }
        .footer { margin-top: 18px; font-size: 8.5px; color: #94a3b8; text-align: center; }
        .holiday td { color: #94a3b8; }
        @media print { .toolbar { display: none !important; } }
        @media screen { .sheet { max-width: 794px; margin: 14px auto; padding: 24px; background: #fff; box-shadow: 0 2px 14px rgba(15,23,42,.15); } body { background: #e2e8f0; } }
    </style>
</head>
<body>
@if($autoPrint)
    <div class="toolbar">
        <span>Pratinjau laporan A4 — pilih <b>Simpan sebagai PDF</b> pada dialog cetak.</span>
        <span>
            <a class="ghost" href="{{ url()->previous() }}">← Kembali</a>
            <button type="button" onclick="window.print()">🖨️ Cetak / Simpan PDF</button>
        </span>
    </div>
@endif
<div class="sheet">
    <h1 class="text-xl sm:text-2xl lg:text-3xl font-bold tracking-tight">Laporan Eksekutif WarungOps AI</h1>
    <table class="meta">
        <tr><td class="muted">Cakupan</td><td><b>{{ $report['scope'] }}</b></td></tr>
        <tr><td class="muted">Periode</td><td><b>{{ $report['period_label'] }}</b></td></tr>
        <tr><td class="muted">Pemilik</td><td>{{ $report['owner_name'] }}</td></tr>
        <tr><td class="muted">Dibuat</td><td>{{ $report['generated_at'] }}</td></tr>
    </table>

    <h2 class="text-base sm:text-lg font-semibold">Ringkasan KPI</h2>
    <table class="kpi">
        <tr>
            <td><div class="lbl">Omzet Bruto</div><div class="val">{{ $rp($t['revenue']) }}</div></td>
            <td><div class="lbl">Modal Bahan (HPP)</div><div class="val">{{ $rp($t['hpp']) }}</div></td>
            <td><div class="lbl">Biaya Operasional</div><div class="val">{{ $rp($t['expense']) }}</div></td>
            <td><div class="lbl">Selisih Stok (Susut)</div><div class="val {{ $t['variance'] > 0 ? 'neg' : '' }}">{{ $rp($t['variance']) }}</div></td>
        </tr>
        <tr>
            <td class="hi"><div class="lbl">Laba Bersih</div><div class="val {{ $t['net_profit'] < 0 ? 'neg' : 'pos' }}">{{ $rp($t['net_profit']) }}</div></td>
            <td><div class="lbl">Margin Laba Bersih</div><div class="val">{{ number_format($t['net_margin_pct'], 1, ',', '.') }}%</div></td>
            <td><div class="lbl">Transaksi Lunas</div><div class="val">{{ number_format($t['transactions'], 0, ',', '.') }}</div></td>
            <td><div class="lbl">Rata-rata / Transaksi</div><div class="val">{{ $rp($t['avg_ticket']) }}</div></td>
        </tr>
    </table>
    <div class="muted" style="font-size:9px;margin-top:2px">Laba Bersih = Omzet − HPP − Biaya Operasional − Selisih Stok Fisik. Hari aktif: {{ $t['active_days'] }} dari {{ count($report['days']) }} hari.</div>

    <h2 class="text-base sm:text-lg font-semibold">Rincian Harian</h2>
    <table class="grid">
        <thead><tr>
            <th>Tanggal</th><th class="r">Trx</th><th class="r">Omzet</th><th class="r">HPP</th><th class="r">Biaya Ops</th><th class="r">Selisih Stok</th><th class="r">Laba Bersih</th>
        </tr></thead>
        <tbody>
        @foreach($report['days'] as $d)
            <tr class="{{ $d['is_holiday'] ? 'holiday' : '' }}">
                <td>{{ $d['day_name'] }}, {{ $d['date_label'] }}</td>
                <td class="r">{{ $d['transactions'] }}</td>
                <td class="r">{{ $rp($d['revenue']) }}</td>
                <td class="r">{{ $rp($d['hpp']) }}</td>
                <td class="r">{{ $rp($d['expense']) }}</td>
                <td class="r {{ $d['variance'] > 0 ? 'neg' : '' }}">{{ $rp($d['variance']) }}</td>
                <td class="r {{ $d['net_profit'] < 0 ? 'neg' : '' }}"><b>{{ $rp($d['net_profit']) }}</b></td>
            </tr>
        @endforeach
            <tr class="total">
                <td>TOTAL</td><td class="r">{{ $t['transactions'] }}</td><td class="r">{{ $rp($t['revenue']) }}</td><td class="r">{{ $rp($t['hpp']) }}</td>
                <td class="r">{{ $rp($t['expense']) }}</td><td class="r">{{ $rp($t['variance']) }}</td><td class="r">{{ $rp($t['net_profit']) }}</td>
            </tr>
        </tbody>
    </table>

    @if(count($report['booths']) > 1)
        <h2 class="text-base sm:text-lg font-semibold">Rincian per Booth</h2>
        <table class="grid">
            <thead><tr><th>Booth</th><th class="r">Trx</th><th class="r">Omzet</th><th class="r">HPP</th><th class="r">Biaya Ops</th><th class="r">Selisih</th><th class="r">Laba Bersih</th></tr></thead>
            <tbody>
            @foreach($report['booths'] as $b)
                <tr>
                    <td>{{ $b['name'] }} <span class="muted">({{ $b['code'] }})</span></td>
                    <td class="r">{{ $b['transactions'] }}</td><td class="r">{{ $rp($b['revenue']) }}</td><td class="r">{{ $rp($b['hpp']) }}</td>
                    <td class="r">{{ $rp($b['expense']) }}</td><td class="r">{{ $rp($b['variance']) }}</td><td class="r"><b>{{ $rp($b['net_profit']) }}</b></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif

    <h2 class="text-base sm:text-lg font-semibold">Menu Terlaris (Top 10)</h2>
    @if(count($report['top_menus']))
        <table class="grid">
            <thead><tr><th>#</th><th>Menu</th><th class="r">Terjual</th><th class="r">Omzet</th><th class="r">Margin Kotor</th></tr></thead>
            <tbody>
            @foreach($report['top_menus'] as $i => $m)
                <tr><td>{{ $i + 1 }}</td><td>{{ $m['menu_name'] }}</td><td class="r">{{ $m['qty_sold'] }}</td><td class="r">{{ $rp($m['revenue']) }}</td><td class="r">{{ $rp($m['gross_margin']) }}</td></tr>
            @endforeach
            </tbody>
        </table>
    @else
        <div class="muted">Belum ada penjualan pada periode ini.</div>
    @endif

    <h2 class="text-base sm:text-lg font-semibold">Biaya Operasional Booth</h2>
    @if(count($report['expense_by_category']))
        <table class="grid">
            <thead><tr><th>Kategori</th><th class="r">Jumlah Nota</th><th class="r">Total</th></tr></thead>
            <tbody>
            @foreach($report['expense_by_category'] as $e)
                <tr><td>{{ $e['category'] }}</td><td class="r">{{ $e['count'] }}</td><td class="r">{{ $rp($e['amount']) }}</td></tr>
            @endforeach
            </tbody>
        </table>
    @else
        <div class="muted">Tidak ada biaya operasional tercatat pada periode ini.</div>
    @endif

    @if(count($report['variance_rows']))
        <h2 class="text-base sm:text-lg font-semibold">Selisih Stok Fisik (Stok Opname)</h2>
        <table class="grid">
            <thead><tr><th>Tanggal</th><th>Booth</th><th>Bahan</th><th class="r">Selisih</th><th class="r">Dampak Biaya</th><th>Alasan</th></tr></thead>
            <tbody>
            @foreach($report['variance_rows'] as $v)
                <tr>
                    <td>{{ $v['date'] }}</td><td>{{ $v['booth'] }}</td><td>{{ $v['ingredient'] }}</td>
                    <td class="r {{ $v['variance_base'] < 0 ? 'neg' : 'pos' }}">{{ number_format($v['variance_base'], 2, ',', '.') }} {{ $v['unit'] }}</td>
                    <td class="r">{{ $rp($v['variance_cost']) }}</td><td>{{ $v['reason'] ?: '—' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif

    <div class="footer">Dibuat otomatis oleh WarungOps AI · angka dihitung deterministik dari rekap & transaksi</div>
</div>
@if($autoPrint)
<script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 400); });</script>
@endif
</body>
</html>
