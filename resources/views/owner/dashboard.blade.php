@extends('layouts.app')
@section('title', 'Dashboard Eksekutif Owner')
@section('page_key', 'owner-dashboard')

@section('content')
<div class="space-y-6" x-data="ownerDashboard({
    selectedBoothId: {{ $selectedBoothId ? $selectedBoothId : 'null' }},
    briefingUrl: '{{ route('owner.ai.briefing') }}',
    csrfToken: '{{ csrf_token() }}'
})">
    {{-- Header & Filter Toolbar --}}
    <div class="space-y-3">
        <div class="flex flex-col gap-1 lg:flex-row lg:items-end lg:justify-between lg:gap-4">
            <div class="min-w-0">
                <h1 class="text-xl sm:text-2xl lg:text-3xl font-bold tracking-tight text-slate-900">Dashboard Operasional & AI Copilot</h1>
                <p class="text-xs text-slate-500 sm:text-sm">Pantau profit bersih, rekap Senin–Minggu, peringatan gudang, dan saran stok Gemini AI.</p>
            </div>

            {{-- Ekspor + pemilih minggu: 2 kolom di mobile, sebaris di tablet/desktop --}}
            <div class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap sm:items-center">
                <label class="col-span-2 flex min-h-[44px] items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-600 sm:col-span-1 sm:min-h-[40px]">
                    <span class="shrink-0">Minggu ISO</span>
                    <input type="week" value="{{ substr((string) $weeklyRecap['iso_year_week'], 0, 4) }}-W{{ substr((string) $weeklyRecap['iso_year_week'], 4, 2) }}"
                           @change="goWeek($event.target.value)"
                           class="min-w-0 flex-1 border-0 bg-transparent p-0 text-sm font-bold tabular-nums text-slate-800 focus:outline-none focus:ring-0">
                </label>
                <a href="{{ route('owner.reports.pdf', $exportQuery) }}" target="_blank" rel="noopener"
                   x-data="{ busy: false }" @click="busy = true; setTimeout(() => busy = false, 2600)" :data-loading="busy ? 'true' : null"
                   class="inline-flex min-h-[44px] items-center justify-center gap-1.5 rounded-xl border border-rose-200 bg-rose-50 px-3 text-xs font-bold text-rose-700 transition hover:bg-rose-100 active:scale-95 sm:min-h-[40px]">
                    📄 Export PDF
                </a>
                <a href="{{ route('owner.reports.excel', $exportQuery) }}"
                   x-data="{ busy: false }" @click="busy = true; setTimeout(() => busy = false, 2600)" :data-loading="busy ? 'true' : null"
                   class="inline-flex min-h-[44px] items-center justify-center gap-1.5 rounded-xl border border-emerald-200 bg-emerald-50 px-3 text-xs font-bold text-emerald-700 transition hover:bg-emerald-100 active:scale-95 sm:min-h-[40px]">
                    📊 Export Excel
                </a>
            </div>
        </div>

        {{-- Pemilih booth (scroll horizontal bila banyak) --}}
        <div class="-mx-3 flex items-center gap-1.5 overflow-x-auto px-3 pb-1 scrollbar-none snap-x-pills sm:mx-0 sm:flex-wrap sm:px-0">
            <a href="{{ route('owner.dashboard', array_filter(['week' => $weeklyRecap['iso_year_week'], 'range' => $rangeMode === 'week' ? null : $rangeMode])) }}"
               class="inline-flex min-h-[40px] shrink-0 items-center rounded-xl border px-3.5 text-xs font-semibold transition {{ !$selectedBoothId ? 'border-slate-900 bg-slate-900 text-white' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50' }}">
                Semua Booth ({{ $booths->count() }})
            </a>
            @foreach($booths as $b)
                <a href="{{ route('owner.dashboard', array_filter(['booth_id' => $b->id, 'week' => $weeklyRecap['iso_year_week'], 'range' => $rangeMode === 'week' ? null : $rangeMode])) }}"
                   class="inline-flex min-h-[40px] shrink-0 items-center rounded-xl border px-3.5 text-xs font-semibold transition {{ $selectedBoothId === $b->id ? 'border-emerald-600 bg-emerald-600 text-white' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50' }}">
                    {{ $b->code }}
                </a>
            @endforeach
        </div>
    </div>

    {{-- Top KPI Cards --}}
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 sm:gap-4 xl:grid-cols-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs transition duration-200 hover:-translate-y-0.5 hover:shadow-md">
            <div class="text-xs font-medium text-slate-500">Omzet Hari Ini (Lunas)</div>
            <div class="mt-1 truncate text-lg sm:text-xl lg:text-2xl leading-tight font-bold text-slate-900 tabular-nums whitespace-nowrap">
                Rp {{ number_format($todayStats['revenue'], 0, ',', '.') }}
            </div>
            <div class="mt-1 text-[11px] text-emerald-600 font-semibold tabular-nums whitespace-nowrap">
                {{ $todayStats['transactions'] }} transaksi lunas
            </div>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs transition duration-200 hover:-translate-y-0.5 hover:shadow-md">
            <div class="text-xs font-medium text-slate-500">Laba Bersih Minggu Ini</div>
            <div class="mt-1 truncate text-lg leading-tight font-bold tabular-nums whitespace-nowrap sm:text-xl lg:text-2xl {{ $weeklyRecap['totals']['net_profit'] >= 0 ? 'text-emerald-600' : 'text-rose-600' }}">
                Rp {{ number_format($weeklyRecap['totals']['net_profit'], 0, ',', '.') }}
            </div>
            <div class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-[11px] text-slate-500 tabular-nums whitespace-nowrap">
                <span>Omzet Rp {{ number_format($weeklyRecap['totals']['revenue'], 0, ',', '.') }}</span>
                @php $marginPct = $weeklyRecap['totals']['revenue'] > 0 ? round($weeklyRecap['totals']['net_profit'] / $weeklyRecap['totals']['revenue'] * 100, 1) : null; @endphp
                @if($marginPct !== null)
                    <span class="rounded-full px-1.5 py-0.5 text-[10px] font-bold {{ $marginPct >= 0 ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' }}">{{ $marginPct >= 0 ? '▲' : '▼' }} Margin {{ number_format(abs($marginPct), 1, ',', '.') }}%</span>
                @endif
            </div>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs transition duration-200 hover:-translate-y-0.5 hover:shadow-md">
            <div class="text-xs font-medium text-slate-500">Tagihan Tertahan (Hold Bill)</div>
            <div class="mt-1 truncate text-lg sm:text-xl lg:text-2xl leading-tight font-bold text-amber-600 tabular-nums whitespace-nowrap">
                {{ $todayStats['hold_count'] }} Nota
            </div>
            <div class="mt-1 text-[11px] text-slate-500">Menunggu pelunasan kasir</div>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs transition duration-200 hover:-translate-y-0.5 hover:shadow-md">
            <div class="text-xs font-medium text-slate-500">Peringatan Stok Kritis</div>
            <div class="mt-1 truncate text-lg leading-tight font-bold tabular-nums whitespace-nowrap sm:text-xl lg:text-2xl {{ ($lowWarehouseItems->count() + $lowBoothStocks->count()) > 0 ? 'text-rose-600' : 'text-emerald-600' }}">
                {{ $lowWarehouseItems->count() }} Gudang · {{ $lowBoothStocks->count() }} Booth
            </div>
            <div class="mt-1 text-[11px] text-slate-500">Perlu restock / belanja</div>
        </div>
    </div>

    {{-- Grafik Tren: Omzet · HPP · Biaya Operasional · Laba Bersih --}}
    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs sm:p-5"
         x-data="trendChart(@js($trend))">
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 mb-4">
            <div>
                <h2 class="text-base sm:text-lg font-bold text-slate-900">Tren Keuangan</h2>
                <p class="text-xs text-slate-500">{{ $rangeLabel }} · {{ $selectedBooth ? $selectedBooth->name : 'Konsolidasi Semua Booth' }}</p>
            </div>
            <div class="-mx-1 flex max-w-full items-center gap-2 overflow-x-auto px-1 scrollbar-none">
                <div class="inline-flex shrink-0 rounded-xl border border-slate-200 bg-slate-50 p-0.5">
                    @php
                        $rangeOptions = ['week' => 'Mingguan (Sen–Min)', '7' => '7 Hari', '14' => '14 Hari', '30' => '30 Hari'];
                    @endphp
                    @foreach($rangeOptions as $key => $label)
                        <a href="{{ route('owner.dashboard', array_filter(['booth_id' => $selectedBoothId, 'week' => $key === 'week' ? $weeklyRecap['iso_year_week'] : null, 'range' => $key === 'week' ? null : $key])) }}"
                           class="inline-flex min-h-[36px] items-center whitespace-nowrap px-3 rounded-[10px] text-[11px] font-bold transition {{ $rangeMode === (string) $key ? 'bg-white text-emerald-700 shadow-2xs' : 'text-slate-500 hover:text-slate-800' }}">
                            {{ $label }}
                        </a>
                    @endforeach
                </div>
                <div class="inline-flex shrink-0 rounded-xl border border-slate-200 bg-slate-50 p-0.5">
                    <button type="button" @click="setType('line')" :disabled="isSwitching" :aria-pressed="type === 'line'" :class="type === 'line' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-500'" class="min-h-[44px] px-3 rounded-[10px] text-[11px] font-bold transition hover:bg-white/70 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500/50 active:scale-[0.98] disabled:cursor-not-allowed disabled:opacity-60">Garis</button>
                    <button type="button" @click="setType('bar')" :disabled="isSwitching" :aria-pressed="type === 'bar'" :class="type === 'bar' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-500'" class="min-h-[44px] px-3 rounded-[10px] text-[11px] font-bold transition hover:bg-white/70 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500/50 active:scale-[0.98] disabled:cursor-not-allowed disabled:opacity-60">Batang</button>
                </div>
            </div>
        </div>

        <div class="flex flex-wrap gap-1.5 mb-3">
            <template x-for="s in series" :key="s.key">
                <button type="button" @click="toggle(s.key)"
                        class="inline-flex min-h-[44px] items-center gap-1.5 rounded-full border px-3 text-[11px] font-bold transition hover:border-slate-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500/50 active:scale-[0.98]"
                        :class="s.visible ? 'border-slate-300 bg-white text-slate-800' : 'border-slate-200 bg-slate-50 text-slate-400'">
                    <span class="h-2.5 w-2.5 rounded-full" :style="`background:${s.visible ? s.color : '#cbd5e1'}`"></span>
                    <span x-text="s.label"></span>
                    <span class="tabular-nums whitespace-nowrap font-semibold text-slate-500" x-text="fmtShort(total(s.key))"></span>
                </button>
            </template>
        </div>

        <div class="relative h-64 w-full sm:h-72 lg:h-80">
            <canvas x-ref="canvas" aria-label="Grafik tren omzet, HPP, biaya operasional, dan laba bersih"></canvas>
            <div x-show="!data.labels || data.labels.length === 0" x-cloak class="absolute inset-0 flex items-center justify-center rounded-xl bg-slate-50 px-4 text-center text-xs text-slate-500">
                Belum ada data keuangan untuk rentang tanggal ini.
            </div>
            <div x-show="failed" x-cloak class="absolute inset-0 flex items-center justify-center rounded-xl bg-slate-50 px-4 text-center text-xs text-slate-500">
                Grafik gagal dimuat. Periksa koneksi internet, lalu muat ulang halaman.
            </div>
        </div>
    </div>

    {{-- Main Grid: AI Daily Briefing + Weekly Recap --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        {{-- AI Daily Briefing --}}
        <div class="lg:col-span-5 rounded-2xl border border-emerald-200 bg-gradient-to-br from-white to-emerald-50/40 p-4 sm:p-5 shadow-2xs flex flex-col">
            <div class="mb-3 flex flex-col items-stretch gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <div class="inline-flex items-center gap-1.5 rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-bold text-emerald-800">
                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-600"></span>
                        Gemini AI Daily Briefing
                    </div>
                    <h2 class="text-base sm:text-lg mt-1.5 font-bold text-slate-900">Ringkasan Profit & Varians Harian</h2>
                    <p class="text-[11px] text-slate-500" x-text="briefingMeta"></p>
                </div>
                <button type="button"
                        @click="generateBriefing()"
                        :disabled="briefingLoading"
                        class="inline-flex min-h-[44px] shrink-0 items-center gap-1.5 rounded-xl bg-emerald-600 px-3.5 text-xs font-bold text-white shadow-xs transition hover:bg-emerald-700 active:scale-95 disabled:opacity-60"
                        :data-loading="briefingLoading ? 'true' : null">
                    <span x-show="!briefingLoading">Buat / Perbarui AI</span>
                    <span x-show="briefingLoading">Menganalisis...</span>
                </button>
            </div>

            {{-- Skeleton Loader --}}
            <div x-show="briefingLoading" x-cloak class="space-y-2.5 py-4 animate-pulse">
                <div class="h-4 bg-emerald-100 rounded w-3/4"></div>
                <div class="h-3 bg-slate-200 rounded w-full"></div>
                <div class="h-3 bg-slate-200 rounded w-5/6"></div>
                <div class="h-3 bg-slate-200 rounded w-2/3"></div>
                <div class="h-4 bg-emerald-100 rounded w-1/2 mt-4"></div>
                <div class="h-3 bg-slate-200 rounded w-4/5"></div>
            </div>

            <div x-show="!briefingLoading" class="prose-ai flex-1">
                <template x-if="briefingHtml">
                    <div x-html="briefingHtml"></div>
                </template>
                <template x-if="!briefingHtml">
                    <div class="rounded-xl border border-dashed border-emerald-200 bg-white/70 p-4 text-center text-xs text-slate-500">
                        Belum ada briefing tersimpan untuk hari ini ({{ now()->format('d M Y') }}). Klik <strong>Buat / Perbarui AI</strong> untuk analisis Gemini 3 Flash.
                    </div>
                </template>
            </div>
        </div>

        {{-- Senin - Minggu Weekly Recap Table & Visual Bar Chart --}}
        <div class="lg:col-span-7 rounded-2xl border border-slate-200 bg-white p-4 sm:p-5 shadow-2xs">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mb-4">
                <div>
                    <h2 class="text-base sm:text-lg font-bold text-slate-900">Rekap Mingguan (Senin – Minggu)</h2>
                    <p class="text-xs text-slate-500">{{ $weeklyRecap['week_label'] }} · {{ $selectedBooth ? $selectedBooth->name : 'Konsolidasi Semua Booth' }}</p>
                </div>
                <div class="flex items-center gap-1.5">
                    <a href="{{ route('owner.dashboard', array_filter(['booth_id' => $selectedBoothId, 'week' => $prevWeek])) }}"
                       class="inline-flex min-h-[40px] items-center rounded-lg border border-slate-200 px-3 text-xs font-semibold text-slate-600 hover:bg-slate-50">← Minggu Lalu</a>
                    <a href="{{ route('owner.dashboard', array_filter(['booth_id' => $selectedBoothId, 'week' => $nextWeek])) }}"
                       class="inline-flex min-h-[40px] items-center rounded-lg border border-slate-200 px-3 text-xs font-semibold text-slate-600 hover:bg-slate-50">Minggu Depan →</a>
                </div>
            </div>

            @php
                $maxRev = max(1, collect($weeklyRecap['days'])->max('total_revenue'));
            @endphp

            {{-- Compact Bar Visualization --}}
            <div class="grid grid-cols-7 gap-2 mb-5 pt-2 items-end h-28 border-b border-slate-100 pb-2">
                @foreach($weeklyRecap['days'] as $day)
                    @php
                        $pct = $day['total_revenue'] > 0 ? max(8, round(($day['total_revenue'] / $maxRev) * 100)) : 4;
                    @endphp
                    <div class="flex flex-col items-center justify-end h-full group" title="{{ $day['day_name'] }}: Rp {{ number_format($day['total_revenue'], 0, ',', '.') }}">
                        <div class="w-full max-w-[32px] rounded-t-lg transition-all {{ $day['is_holiday'] ? 'bg-slate-200' : 'bg-emerald-500 group-hover:bg-emerald-600' }}"
                             style="height: {{ $pct }}%"></div>
                        <div class="mt-1.5 text-[10px] font-bold {{ $day['is_holiday'] ? 'text-slate-400' : 'text-slate-700' }}">
                            {{ substr($day['day_name'], 0, 3) }}
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="hidden overflow-x-auto md:block">
                <table class="sticky-first-col w-full text-xs">
                    <thead>
                        <tr class="border-b border-slate-200 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                            <th class="py-2 pr-2">Hari</th>
                            <th class="py-2 px-2 text-right">Trx</th>
                            <th class="py-2 px-2 text-right">Omzet</th>
                            <th class="py-2 px-2 text-right">HPP</th>
                            <th class="py-2 px-2 text-right">Biaya Booth</th>
                            <th class="py-2 pl-2 text-right">Laba Bersih</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 tabular-nums">
                        @foreach($weeklyRecap['days'] as $day)
                            <tr class="{{ $day['is_holiday'] ? 'bg-slate-50/70 text-slate-400' : 'hover:bg-slate-50' }}">
                                <td class="py-2 pr-2 font-medium text-slate-800">
                                    <span>{{ $day['day_name'] }}</span>
                                    <span class="text-[10px] text-slate-400 ml-1">{{ $day['date_label'] }}</span>
                                    @if($day['is_holiday'])
                                        <span class="ml-1 inline-block rounded bg-slate-200 px-1.5 py-0.5 text-[9px] font-bold text-slate-600">LIBUR</span>
                                    @endif
                                </td>
                                <td class="py-2 px-2 text-right">{{ $day['total_transactions'] }}</td>
                                <td class="py-2 px-2 text-right font-medium text-slate-800">Rp {{ number_format($day['total_revenue'], 0, ',', '.') }}</td>
                                <td class="py-2 px-2 text-right">Rp {{ number_format($day['total_hpp_used'], 0, ',', '.') }}</td>
                                <td class="py-2 px-2 text-right text-amber-700">Rp {{ number_format($day['total_operational_expense'], 0, ',', '.') }}</td>
                                <td class="py-2 pl-2 text-right font-bold {{ $day['net_profit'] >= 0 ? 'text-emerald-700' : 'text-rose-600' }}">
                                    Rp {{ number_format($day['net_profit'], 0, ',', '.') }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="border-t-2 border-slate-200 bg-slate-50 font-bold tabular-nums text-slate-900">
                            <td class="py-2.5 pr-2">Total ({{ $weeklyRecap['totals']['active_days'] }} hari aktif)</td>
                            <td class="py-2.5 px-2 text-right">{{ $weeklyRecap['totals']['transactions'] }}</td>
                            <td class="py-2.5 px-2 text-right">Rp {{ number_format($weeklyRecap['totals']['revenue'], 0, ',', '.') }}</td>
                            <td class="py-2.5 px-2 text-right">Rp {{ number_format($weeklyRecap['totals']['hpp'], 0, ',', '.') }}</td>
                            <td class="py-2.5 px-2 text-right text-amber-700">Rp {{ number_format($weeklyRecap['totals']['expense'], 0, ',', '.') }}</td>
                            <td class="py-2.5 pl-2 text-right text-emerald-700">Rp {{ number_format($weeklyRecap['totals']['net_profit'], 0, ',', '.') }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            {{-- Kartu ringkas untuk mobile --}}
            <div class="space-y-2 md:hidden">
                @foreach($weeklyRecap['days'] as $day)
                    <div class="rounded-xl border px-3 py-2.5 {{ $day['is_holiday'] ? 'border-slate-100 bg-slate-50/70' : 'border-slate-200 bg-white' }}">
                        <div class="flex items-center justify-between gap-2">
                            <div class="text-sm font-bold {{ $day['is_holiday'] ? 'text-slate-400' : 'text-slate-800' }}">
                                {{ $day['day_name'] }} <span class="text-[11px] font-medium text-slate-400">{{ $day['date_label'] }}</span>
                                @if($day['is_holiday'])<span class="ml-1 rounded bg-slate-200 px-1.5 py-0.5 text-[9px] font-bold text-slate-600">LIBUR</span>@endif
                            </div>
                            <div class="text-sm font-black tabular-nums whitespace-nowrap {{ $day['net_profit'] >= 0 ? 'text-emerald-700' : 'text-rose-600' }}">Rp {{ number_format($day['net_profit'], 0, ',', '.') }}</div>
                        </div>
                        <div class="mt-1.5 grid grid-cols-3 gap-2 text-[11px] tabular-nums whitespace-nowrap text-slate-500">
                            <div><div class="text-[10px] uppercase">Omzet</div><div class="font-semibold text-slate-700">Rp {{ number_format($day['total_revenue'], 0, ',', '.') }}</div></div>
                            <div><div class="text-[10px] uppercase">HPP</div><div class="font-semibold text-slate-700">Rp {{ number_format($day['total_hpp_used'], 0, ',', '.') }}</div></div>
                            <div><div class="text-[10px] uppercase">Biaya</div><div class="font-semibold text-amber-700">Rp {{ number_format($day['total_operational_expense'], 0, ',', '.') }}</div></div>
                        </div>
                    </div>
                @endforeach
                <div class="rounded-xl bg-slate-900 px-3 py-3 text-white">
                    <div class="flex items-center justify-between text-xs"><span class="font-semibold">Total ({{ $weeklyRecap['totals']['active_days'] }} hari aktif)</span><span class="tabular-nums whitespace-nowrap text-slate-300">{{ $weeklyRecap['totals']['transactions'] }} trx</span></div>
                    <div class="mt-1 flex items-center justify-between"><span class="text-[11px] text-slate-300">Laba Bersih</span><span class="text-base font-black tabular-nums whitespace-nowrap text-emerald-300">Rp {{ number_format($weeklyRecap['totals']['net_profit'], 0, ',', '.') }}</span></div>
                </div>
            </div>
        </div>
    </div>

    {{-- Bottom Row: AI Par-Level Recommender & Inventory Alerts --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        {{-- Feature B: AI Field Stock & Prep Recommender --}}
        <div class="lg:col-span-7 min-w-0 rounded-2xl border border-slate-200 bg-white p-4 sm:p-5 shadow-2xs">
            <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3 mb-4">
                <div class="min-w-0 flex-1">
                    <h2 class="text-base sm:text-lg font-bold text-slate-900">AI Rekomendasi Par Level Stok Booth</h2>
                    <p class="mt-0.5 text-xs leading-relaxed text-slate-500">Gemini menganalisis pola penjualan 21 hari terakhir untuk menyarankan stok ideal per booth.</p>
                </div>
                <div class="flex flex-wrap sm:flex-nowrap items-center gap-2 min-w-0 shrink-0">
                    <select x-model="parBoothId" class="min-h-[44px] min-w-0 flex-1 max-w-full sm:w-48 sm:flex-none truncate rounded-xl border border-slate-200 bg-slate-50 px-3 text-xs font-semibold text-slate-700">
                        @foreach($booths as $b)
                            <option value="{{ $b->id }}">{{ $b->code }} — {{ $b->name }}</option>
                        @endforeach
                    </select>
                    <button type="button"
                            @click="runParRecommender()"
                            :disabled="parLoading || !parBoothId"
                            class="min-h-[44px] shrink-0 whitespace-nowrap rounded-xl bg-slate-900 px-4 text-xs font-bold text-white transition hover:bg-slate-800 active:scale-95 disabled:opacity-50"
                            :data-loading="parLoading ? 'true' : null">
                        <span x-show="!parLoading">Analisis Par AI</span>
                        <span x-show="parLoading">Menghitung...</span>
                    </button>
                </div>
            </div>

            <template x-if="parResult">
                <div class="space-y-3 min-w-0">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 rounded-xl bg-emerald-50 border border-emerald-200 px-3.5 py-2.5 text-xs text-emerald-900">
                        <span class="min-w-0 flex-1 break-words leading-relaxed" x-text="parResult.summary_note"></span>
                        <form method="POST" :action="`/owner/booths/${parBoothId}/apply-all-par`" class="shrink-0">
                            @csrf
                            <button type="submit" class="w-full sm:w-auto min-h-[38px] shrink-0 whitespace-nowrap rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-emerald-700 active:scale-95 transition">
                                Terapkan Semua (1-Klik)
                            </button>
                        </form>
                    </div>
                    <div class="overflow-x-auto max-h-64 rounded-xl border border-slate-100">
                        <table class="w-full min-w-[540px] text-xs">
                            <thead class="bg-slate-50/80">
                                <tr class="border-b border-slate-200 text-left text-[11px] font-semibold text-slate-500 uppercase">
                                    <th class="px-3 py-2">Bahan</th>
                                    <th class="px-2.5 py-2 text-right whitespace-nowrap">Par Saat Ini</th>
                                    <th class="px-2.5 py-2 text-right whitespace-nowrap">Saran AI</th>
                                    <th class="px-3 py-2">Alasan Gemini AI</th>
                                    <th class="px-3 py-2 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <template x-for="item in parResult.recommendations" :key="item.booth_stock_id">
                                    <tr class="hover:bg-slate-50/60">
                                        <td class="px-3 py-2 font-semibold text-slate-800" x-text="item.ingredient_name"></td>
                                        <td class="px-2.5 py-2 text-right tabular-nums whitespace-nowrap text-slate-500" x-text="item.current_par_display"></td>
                                        <td class="px-2.5 py-2 text-right tabular-nums whitespace-nowrap font-bold text-emerald-700" x-text="item.suggested_par_display"></td>
                                        <td class="px-3 py-2 text-[11px] leading-relaxed text-slate-600 max-w-[16rem] break-words" x-text="item.reason"></td>
                                        <td class="px-3 py-2 text-right whitespace-nowrap">
                                            <form method="POST" :action="`/owner/booth-stocks/${item.booth_stock_id}/apply-par`">
                                                @csrf
                                                <button type="submit" class="rounded-lg bg-slate-100 px-2.5 py-1 text-[11px] font-semibold text-slate-700 hover:bg-emerald-100 hover:text-emerald-800">
                                                    Terapkan
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </div>
            </template>

            <template x-if="!parResult">
                @if($aiSuggestedStocks->isNotEmpty())
                    <div class="space-y-2 min-w-0">
                        <div class="text-xs font-semibold text-slate-600">Saran Par Level AI Tersimpan:</div>
                        <div class="overflow-x-auto max-h-56 rounded-xl border border-slate-100">
                            <table class="w-full min-w-[460px] text-xs">
                                <thead class="bg-slate-50/80">
                                    <tr class="border-b border-slate-200 text-left text-[11px] text-slate-500 uppercase">
                                        <th class="px-3 py-2">Booth</th>
                                        <th class="px-2.5 py-2">Bahan</th>
                                        <th class="px-2.5 py-2 text-right whitespace-nowrap">Par Sekarang</th>
                                        <th class="px-2.5 py-2 text-right whitespace-nowrap">Saran AI</th>
                                        <th class="px-3 py-2 text-right">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 tabular-nums">
                                    @foreach($aiSuggestedStocks as $s)
                                        <tr class="hover:bg-slate-50/60">
                                            <td class="px-3 py-2 text-slate-500 whitespace-nowrap">{{ $s['booth_name'] }}</td>
                                            <td class="px-2.5 py-2 font-semibold text-slate-800">{{ $s['ingredient_name'] }}</td>
                                            <td class="px-2.5 py-2 text-right whitespace-nowrap">{{ $s['current_par_display'] }}</td>
                                            <td class="px-2.5 py-2 text-right font-bold text-emerald-700 whitespace-nowrap">{{ $s['ai_suggested_display'] }}</td>
                                            <td class="px-3 py-2 text-right whitespace-nowrap">
                                                <form method="POST" action="{{ route('owner.ai.par.apply', $s['id']) }}">
                                                    @csrf
                                                    <button type="submit" class="rounded-lg bg-emerald-50 px-2.5 py-1 text-[11px] font-semibold text-emerald-700 hover:bg-emerald-100">Terapkan</button>
                                                </form>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @else
                    <div class="rounded-xl border border-dashed border-slate-200 p-6 text-center text-xs text-slate-500">
                        Pilih booth lalu klik <strong>Analisis Par AI</strong> untuk mendapatkan rekomendasi target stok par level berbasis riwayat transaksi.
                    </div>
                @endif
            </template>
        </div>

        {{-- Alerts Panel --}}
        <div class="lg:col-span-5 min-w-0 rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="text-base sm:text-lg font-bold text-slate-900">Peringatan Gudang & Booth</h2>
                <a href="{{ route('owner.warehouse.index') }}" class="text-xs font-semibold text-emerald-600 hover:underline">Kelola Gudang →</a>
            </div>

            <div>
                <h3 class="text-base sm:text-lg font-bold uppercase tracking-wider text-rose-600 mb-2">Stok Gudang Utama Menipis</h3>
                @forelse($lowWarehouseItems as $w)
                    <div class="flex items-center justify-between rounded-xl bg-rose-50/70 border border-rose-100 px-3 py-2 mb-1.5 text-xs">
                        <div>
                            <span class="font-semibold text-slate-800">{{ $w['name'] }}</span>
                            <span class="text-[11px] text-slate-500 ml-1">({{ $w['sku'] }})</span>
                        </div>
                        <div class="text-right tabular-nums whitespace-nowrap">
                            <span class="font-bold text-rose-700">{{ $w['stock_display'] }}</span>
                            <span class="block text-[10px] text-slate-500">Min: {{ $w['alert_display'] }}</span>
                        </div>
                    </div>
                @empty
                    <div class="rounded-xl bg-emerald-50/60 border border-emerald-100 px-3 py-2 text-xs text-emerald-800">
                        Semua stok Gudang Utama di atas batas minimum aman.
                    </div>
                @endforelse
            </div>

            <div>
                <h3 class="text-base sm:text-lg font-bold uppercase tracking-wider text-amber-600 mb-2">Stok Booth Di Bawah Par Level</h3>
                <div class="max-h-48 overflow-y-auto space-y-1.5">
                    @forelse($lowBoothStocks as $b)
                        <div class="flex items-center justify-between rounded-xl bg-amber-50/70 border border-amber-100 px-3 py-2 text-xs">
                            <div>
                                <div class="font-semibold text-slate-800">{{ $b['ingredient_name'] }}</div>
                                <div class="text-[10px] text-slate-500">{{ $b['booth_name'] }}</div>
                            </div>
                            <div class="text-right tabular-nums whitespace-nowrap">
                                <span class="font-bold text-amber-800">{{ $b['current_display'] }}</span>
                                <span class="block text-[10px] text-slate-500">Par: {{ $b['par_display'] }}</span>
                            </div>
                        </div>
                    @empty
                        <div class="rounded-xl bg-emerald-50/60 border border-emerald-100 px-3 py-2 text-xs text-emerald-800">
                            Semua stok booth memenuhi Target Par Level.
                        </div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

</div>
@endsection

@push('scripts')
<script>
    function trendChart(data) {
        const SERIES = [
            { key: 'revenue', label: 'Omzet', color: '#0f172a', visible: true },
            { key: 'hpp', label: 'Modal Bahan (HPP)', color: '#f59e0b', visible: true },
            { key: 'expense', label: 'Biaya Operasional', color: '#64748b', visible: true },
            { key: 'net_profit', label: 'Laba Bersih', color: '#10b981', visible: true },
        ];
        const CDN = 'https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js';
        const rupiah = (v) => (v < 0 ? '−' : '') + 'Rp ' + Math.abs(Math.round(v)).toLocaleString('id-ID');

        return {
            data, series: SERIES.map(s => ({ ...s })), type: 'line', chart: null,
            failed: false, isSwitching: false, switchTimer: null, renderToken: 0,

            init() {
                this.loadLib().then(() => {
                    if (this.$refs.canvas?.isConnected) this.render();
                }).catch(() => { this.failed = true; });
            },
            destroy() {
                clearTimeout(this.switchTimer);
                this.renderToken++;
                const canvas = this.$refs.canvas;
                if (window.warungOpsCharts) window.warungOpsCharts.destroy(canvas);
                else {
                    try { this.chart?.destroy(); } catch (_) {}
                    try { window.Chart?.getChart(canvas)?.destroy(); } catch (_) {}
                }
                this.chart = null;
            },
            loadLib() {
                if (window.Chart) return Promise.resolve();
                if (window.__chartJsPromise) return window.__chartJsPromise;
                window.__chartJsPromise = new Promise((resolve, reject) => {
                    const el = document.createElement('script');
                    el.src = CDN; el.async = true;
                    el.onload = () => window.Chart ? resolve() : reject(new Error('Chart.js tidak tersedia'));
                    el.onerror = () => { window.__chartJsPromise = null; reject(new Error('Gagal memuat Chart.js')); };
                    document.head.appendChild(el);
                });
                return window.__chartJsPromise;
            },
            datasets() {
                return this.series.filter(s => s.visible).map(s => ({
                    label: s.label, data: this.data[s.key], borderColor: s.color,
                    backgroundColor: this.type === 'bar' ? s.color + 'cc' : s.color + '22',
                    borderWidth: 2, tension: 0.3,
                    pointRadius: (this.data.labels || []).length > 15 ? 0 : 3,
                    fill: false, borderRadius: 4,
                }));
            },
            render() {
                const canvas = this.$refs.canvas;
                if (!canvas || !canvas.isConnected || !window.Chart) return;
                const token = ++this.renderToken;
                try {
                    window.warungOpsCharts?.destroy(canvas);
                    try { this.chart?.destroy(); } catch (_) {}
                    try { window.Chart.getChart(canvas)?.destroy(); } catch (_) {}
                    if (token !== this.renderToken || !canvas.isConnected) return;
                    this.chart = new window.Chart(canvas, {
                        type: this.type,
                        data: { labels: this.data.labels || [], datasets: this.datasets() },
                        options: {
                            responsive: true, maintainAspectRatio: false,
                            animation: { duration: 220 },
                            interaction: { mode: 'index', intersect: false },
                            plugins: {
                                legend: { display: false },
                                tooltip: { callbacks: { label: (c) => ` ${c.dataset.label}: ${rupiah(c.parsed.y)}` } },
                            },
                            scales: {
                                x: { grid: { display: false }, ticks: { maxRotation: 0, autoSkip: true, font: { size: 10 } } },
                                y: { ticks: { font: { size: 10 }, callback: (v) => this.fmtShort(v) }, grid: { color: '#f1f5f9' } },
                            },
                        },
                    });
                    window.warungOpsCharts?.register(canvas, this.chart);
                } catch (error) {
                    console.error('[WarungOps] Gagal merender grafik:', error);
                    this.failed = true;
                }
            },
            update() {
                if (!this.chart || !this.$refs.canvas?.isConnected) return;
                this.chart.data.datasets = this.datasets();
                this.chart.update('none');
            },
            setType(nextType) {
                if (!['line', 'bar'].includes(nextType) || this.isSwitching || this.type === nextType) return;
                this.isSwitching = true;
                this.type = nextType;
                clearTimeout(this.switchTimer);
                this.switchTimer = setTimeout(() => {
                    if (this.$refs.canvas?.isConnected) this.render();
                    this.isSwitching = false;
                }, 140);
            },
            toggle(key) {
                const item = this.series.find(x => x.key === key);
                if (!item) return;
                item.visible = !item.visible;
                this.update();
            },
            total(key) { return (this.data[key] || []).reduce((a, b) => a + b, 0); },
            fmtShort(v) {
                const a = Math.abs(v), sign = v < 0 ? '−' : '';
                if (a >= 1e9) return sign + (a / 1e9).toFixed(1).replace('.', ',') + ' M';
                if (a >= 1e6) return sign + (a / 1e6).toFixed(1).replace('.', ',') + ' jt';
                if (a >= 1e3) return sign + Math.round(a / 1e3) + ' rb';
                return sign + Math.round(a);
            },
        };
    }

    function ownerDashboard(cfg) {
        return {
            selectedBoothId: cfg.selectedBoothId,
            briefingHtml: @json($briefingHtml),
            briefingMeta: @json($briefing ? "Model: {$briefing->model_used} · Diperbarui pukul ".$briefing->updated_at->format('H:i') : 'Belum digenerate hari ini'),
            briefingLoading: false,
            parBoothId: {{ $booths->first()?->id ?? 'null' }},
            parLoading: false,
            parResult: null,

            // Pilih minggu ISO dari <input type="week"> → navigasi SPA tanpa reload
            goWeek(value) {
                const m = /^(\d{4})-W(\d{2})$/.exec(value || '');
                if (!m) return;
                const params = new URLSearchParams();
                if (this.selectedBoothId) params.set('booth_id', this.selectedBoothId);
                params.set('week', m[1] + m[2]);
                const url = '{{ route('owner.dashboard') }}?' + params.toString();
                if (window.WarungOps) { window.WarungOps.visit(url); } else { window.location.href = url; }
            },

            async generateBriefing() {
                this.briefingLoading = true;
                try {
                    const res = await fetch(cfg.briefingUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': cfg.csrfToken,
                        },
                        body: JSON.stringify({ booth_id: this.selectedBoothId })
                    });
                    const data = await res.json();
                    if (res.ok) {
                        this.briefingHtml = data.html;
                        this.briefingMeta = `Model: ${data.model_used} · Diperbarui pukul ${data.updated_at}`;
                    }
                } finally {
                    this.briefingLoading = false;
                }
            },

            async runParRecommender() {
                if (!this.parBoothId) return;
                this.parLoading = true;
                try {
                    const res = await fetch(`/owner/booths/${this.parBoothId}/ai-par-recommend`, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': cfg.csrfToken,
                        }
                    });
                    if (res.ok) {
                        this.parResult = await res.json();
                    }
                } finally {
                    this.parLoading = false;
                }
            }
        };
    }
</script>
@endpush
