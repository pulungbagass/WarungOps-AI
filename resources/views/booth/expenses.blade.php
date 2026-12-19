@extends('layouts.app')
@section('title', 'Pengeluaran & Rekap Mingguan — '.$booth->name)

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    {{-- Record Expense Form --}}
    <div class="lg:col-span-4 space-y-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs">
            <h1 class="text-xl sm:text-2xl lg:text-3xl font-bold text-slate-900">Catat Biaya Operasional Booth</h1>
            <p class="text-xs text-slate-500 mt-0.5 mb-4">Terpisah dari layar kasir POS. Otomatis memotong Laba Bersih pada rekap hari terkait.</p>

            @if($boothPermissions['can_record_expense'])
                <form method="POST" action="{{ route('booth.expenses.store', $booth) }}" class="space-y-3 text-sm">
                    @csrf
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Tanggal Pengeluaran</label>
                        <input type="date" name="expense_date" value="{{ now()->toDateString() }}" required
                               class="w-full rounded-xl border border-slate-200 px-3 py-2">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Kategori Biaya</label>
                        <select name="category" required class="w-full rounded-xl border border-slate-200 px-3 py-2">
                            @foreach($categories as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Keterangan Pengeluaran</label>
                        <input type="text" name="title" required placeholder="Contoh: Isi ulang gas LPG 3kg"
                               class="w-full rounded-xl border border-slate-200 px-3 py-2">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Nominal (Rp)</label>
                        <input type="number" step="500" min="1" name="amount" required placeholder="22000"
                               class="w-full rounded-xl border border-slate-200 px-3 py-2 tabular-nums font-bold">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Catatan Nota (Opsional)</label>
                        <textarea name="receipt_note" rows="2" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs"></textarea>
                    </div>
                    <button type="submit" class="w-full rounded-xl bg-amber-500 py-2.5 text-xs font-bold text-white hover:bg-amber-600 active:scale-95 transition">
                        Simpan Pengeluaran Booth
                    </button>
                </form>
            @else
                <div class="rounded-xl bg-slate-50 p-4 text-xs text-slate-500">
                    Akun Anda hanya memiliki akses lihat untuk pengeluaran booth ini.
                </div>
            @endif
        </div>
    </div>

    {{-- Weekly Recap + Expense History --}}
    <div class="lg:col-span-8 space-y-5">
        {{-- Booth Senin - Minggu Recap --}}
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mb-4">
                <div>
                    <h2 class="text-base sm:text-lg font-bold text-slate-900">Rekap Mingguan Booth (Senin – Minggu)</h2>
                    <p class="text-xs text-slate-500">{{ $weeklyRecap['week_label'] }} · {{ $booth->name }}</p>
                </div>
                <div class="flex items-center gap-1.5">
                    <a href="{{ route('booth.expenses', [$booth, 'week' => $prevWeek]) }}" class="rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-semibold hover:bg-slate-50">← Lalu</a>
                    <a href="{{ route('booth.expenses', [$booth, 'week' => $nextWeek]) }}" class="rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-semibold hover:bg-slate-50">Depan →</a>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="sticky-first-col w-full text-xs">
                    <thead>
                        <tr class="border-b border-slate-200 text-left text-[11px] font-bold uppercase text-slate-500">
                            <th class="py-2">Hari</th>
                            <th class="py-2 text-right">Trx</th>
                            <th class="py-2 text-right">Omzet</th>
                            <th class="py-2 text-right">HPP</th>
                            <th class="py-2 text-right">Biaya Booth</th>
                            <th class="py-2 text-right">Laba Bersih</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 tabular-nums">
                        @foreach($weeklyRecap['days'] as $day)
                            <tr class="{{ $day['is_holiday'] ? 'bg-slate-50 text-slate-400' : '' }}">
                                <td class="py-2 font-medium text-slate-800">
                                    {{ $day['day_name'] }} <span class="text-[10px] text-slate-400">{{ $day['date_label'] }}</span>
                                    @if($day['is_holiday'])
                                        <span class="ml-1 rounded bg-slate-200 px-1.5 py-0.5 text-[9px] font-bold text-slate-600">LIBUR</span>
                                    @endif
                                </td>
                                <td class="py-2 text-right">{{ $day['total_transactions'] }}</td>
                                <td class="py-2 text-right font-semibold">Rp {{ number_format($day['total_revenue'], 0, ',', '.') }}</td>
                                <td class="py-2 text-right">Rp {{ number_format($day['total_hpp_used'], 0, ',', '.') }}</td>
                                <td class="py-2 text-right text-amber-700">Rp {{ number_format($day['total_operational_expense'], 0, ',', '.') }}</td>
                                <td class="py-2 text-right font-bold {{ $day['net_profit'] >= 0 ? 'text-emerald-700' : 'text-rose-600' }}">
                                    Rp {{ number_format($day['net_profit'], 0, ',', '.') }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="border-t-2 border-slate-200 bg-slate-50 font-bold tabular-nums text-slate-900">
                            <td class="py-2.5">Total</td>
                            <td class="py-2.5 text-right">{{ $weeklyRecap['totals']['transactions'] }}</td>
                            <td class="py-2.5 text-right">Rp {{ number_format($weeklyRecap['totals']['revenue'], 0, ',', '.') }}</td>
                            <td class="py-2.5 text-right">Rp {{ number_format($weeklyRecap['totals']['hpp'], 0, ',', '.') }}</td>
                            <td class="py-2.5 text-right text-amber-700">Rp {{ number_format($weeklyRecap['totals']['expense'], 0, ',', '.') }}</td>
                            <td class="py-2.5 text-right text-emerald-700">Rp {{ number_format($weeklyRecap['totals']['net_profit'], 0, ',', '.') }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        {{-- Expense Ledger --}}
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs">
            <h2 class="text-base sm:text-lg font-bold text-slate-900 mb-3">Riwayat Pengeluaran Booth</h2>
            <div class="overflow-x-auto">
                <table class="sticky-first-col w-full text-xs">
                    <thead>
                        <tr class="border-b border-slate-200 text-left text-[11px] font-bold uppercase text-slate-500">
                            <th class="py-2">Tanggal</th>
                            <th class="py-2">Kategori</th>
                            <th class="py-2">Keterangan</th>
                            <th class="py-2">Dicatat Oleh</th>
                            <th class="py-2 text-right">Nominal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 tabular-nums">
                        @forelse($expenses as $exp)
                            <tr>
                                <td class="py-2 text-slate-500">{{ $exp->expense_date->format('d M Y') }}</td>
                                <td class="py-2"><span class="rounded bg-amber-50 px-2 py-0.5 text-[10px] font-bold text-amber-800">{{ $categories[$exp->category] ?? $exp->category }}</span></td>
                                <td class="py-2 font-semibold text-slate-800">{{ $exp->title }}</td>
                                <td class="py-2 text-slate-500">{{ $exp->recorder?->name }}</td>
                                <td class="py-2 text-right font-bold text-rose-600">Rp {{ number_format($exp->amount, 0, ',', '.') }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-6 text-center text-slate-400">Belum ada catatan pengeluaran booth.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
