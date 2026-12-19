@extends('layouts.app')
@section('title', 'Stok Booth & Prep Batch — '.$booth->name)
@section('page_key', 'booth-inventory')

@section('content')
@php
    $deficitCount = $stocks->where('needs_restock', true)->count();
@endphp
<div class="space-y-6" x-data="{ manualModal: false, returnModal: false, tab: new URLSearchParams(window.location.search).get('tab') === 'opname' ? 'opname' : 'stock' }">
    <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <h1 class="text-xl sm:text-2xl lg:text-3xl font-bold tracking-tight text-slate-900">Stok Lapangan & Prep Batch ({{ $booth->code }})</h1>
            <p class="text-xs sm:text-sm text-slate-500">Stok booth bersifat persisten (tidak reset otomatis saat ganti hari). Gunakan Auto-Restock untuk isi ulang hingga Target Par Level.</p>
        </div>

        @if($boothPermissions['can_restock'])
            <div class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap sm:items-center">
                <button type="button" @click="manualModal = true"
                        class="min-h-[44px] rounded-xl border border-slate-200 bg-white px-3.5 text-xs font-bold text-slate-700 transition hover:bg-slate-50 active:scale-95">
                    Transfer Manual
                </button>
                <button type="button" @click="tab = 'opname'; $nextTick(() => window.scrollTo({ top: 0, behavior: 'smooth' }))"
                        class="min-h-[44px] rounded-xl border border-amber-300 bg-amber-50 px-3.5 text-xs font-bold text-amber-800 transition hover:bg-amber-100 active:scale-95">
                    📋 Stok Opname (Cek Fisik)
                </button>
                <button type="button" @click="returnModal = true"
                        class="min-h-[44px] rounded-xl border border-slate-200 bg-white px-3.5 text-xs font-bold text-slate-700 transition hover:bg-slate-50 active:scale-95">
                    Retur ke Gudang
                </button>
                <form method="POST" action="{{ route('booth.inventory.auto_restock', $booth) }}" class="col-span-2 sm:col-span-1">
                    @csrf
                    <button type="submit"
                            class="min-h-[44px] w-full rounded-xl bg-emerald-600 px-4 text-xs font-bold text-white shadow-sm transition hover:bg-emerald-700 active:scale-95 sm:w-auto sm:text-sm">
                        ⚡ 1-Klik Auto-Restock ({{ $deficitCount }} item kurang)
                    </button>
                </form>
            </div>
        @endif
    </div>


    {{-- Tab: Stok Saat Ini · Stok Opname · Menu Ready-Batch --}}
    <div class="-mx-3 overflow-x-auto px-3 scrollbar-none sm:mx-0 sm:px-0" role="tablist">
        <div class="inline-flex min-w-full gap-1 rounded-2xl border border-slate-200 bg-white p-1 shadow-2xs sm:min-w-0">
            <button type="button" role="tab" @click="tab = 'stock'" :aria-selected="tab === 'stock'"
                    class="inline-flex min-h-[44px] flex-1 items-center justify-center gap-1.5 whitespace-nowrap rounded-xl px-4 text-xs font-bold transition sm:flex-none"
                    :class="tab === 'stock' ? 'bg-emerald-600 text-white shadow-2xs' : 'text-slate-600 hover:bg-slate-50'">
                Stok Saat Ini
                @if($deficitCount > 0)<span class="rounded-full bg-amber-400 px-1.5 text-[10px] font-black tabular-nums whitespace-nowrap text-amber-950">{{ $deficitCount }}</span>@endif
            </button>
            @if($boothPermissions['can_restock'])
                <button type="button" role="tab" @click="tab = 'opname'" :aria-selected="tab === 'opname'"
                        class="inline-flex min-h-[44px] flex-1 items-center justify-center whitespace-nowrap rounded-xl px-4 text-xs font-bold transition sm:flex-none"
                        :class="tab === 'opname' ? 'bg-amber-500 text-white shadow-2xs' : 'text-slate-600 hover:bg-slate-50'">
                    Stok Opname / Cek Fisik
                </button>
            @endif
            <button type="button" role="tab" @click="tab = 'ready'" :aria-selected="tab === 'ready'"
                    class="inline-flex min-h-[44px] flex-1 items-center justify-center gap-1.5 whitespace-nowrap rounded-xl px-4 text-xs font-bold transition sm:flex-none"
                    :class="tab === 'ready' ? 'bg-slate-900 text-white shadow-2xs' : 'text-slate-600 hover:bg-slate-50'">
                Menu Ready-Batch
                <span class="rounded-full bg-slate-200 px-1.5 text-[10px] font-black tabular-nums whitespace-nowrap text-slate-700">{{ $readyBatchMenus->count() }}</span>
            </button>
        </div>
    </div>

    <div x-show="tab === 'stock'" class="space-y-6">
    {{-- Persistent Booth Stock Table --}}
    <div class="rounded-2xl border border-slate-200 bg-white shadow-2xs overflow-hidden">
        <div class="flex flex-col gap-1 border-b border-slate-200 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5 sm:py-4">
            <h2 class="text-base sm:text-lg font-bold text-slate-900">Stok Persisten Booth ({{ $stocks->count() }} Bahan)</h2>
            <span class="text-xs text-slate-500">Saran Par AI muncul setelah Owner menjalankan Analisis Par AI</span>
        </div>
        <div class="hidden overflow-x-auto md:block">
            <table class="sticky-first-col w-full text-xs lg:text-sm">
                <thead class="bg-slate-50 border-b border-slate-200 text-left text-[11px] font-bold uppercase text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Bahan</th>
                        <th class="px-4 py-3 text-right">Stok Booth</th>
                        <th class="px-4 py-3 text-right">Target Par Level</th>
                        <th class="px-4 py-3 text-right">Kekurangan</th>
                        <th class="px-4 py-3 text-right">Saran AI</th>
                        <th class="px-4 py-3 text-right">Sisa Gudang Pusat</th>
                        @if(auth()->user()->isOwner())
                            <th class="px-4 py-3 text-right">Ubah Par</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 tabular-nums">
                    @foreach($stocks as $st)
                        <tr class="{{ $st->needs_restock ? 'bg-amber-50/40' : 'hover:bg-slate-50' }}">
                            <td class="px-4 py-3">
                                <div class="font-bold text-slate-900">{{ $st->ingredient->name }}</div>
                                <div class="text-[11px] text-slate-500">{{ $st->ingredient->sku }}</div>
                            </td>
                            <td class="px-4 py-3 text-right font-bold {{ $st->needs_restock ? 'text-amber-700' : 'text-emerald-700' }}">
                                {{ $st->current_display }}
                            </td>
                            <td class="px-4 py-3 text-right text-slate-700">{{ $st->par_display }}</td>
                            <td class="px-4 py-3 text-right font-semibold {{ $st->needs_restock ? 'text-rose-600' : 'text-slate-400' }}">
                                {{ $st->needed_display }}
                            </td>
                            <td class="px-4 py-3 text-right font-semibold text-emerald-700">
                                {{ $st->ai_suggested_display ?? '-' }}
                            </td>
                            <td class="px-4 py-3 text-right text-slate-600">{{ $st->warehouse_display }}</td>
                            @if(auth()->user()->isOwner())
                                <td class="px-4 py-3 text-right">
                                    <form method="POST" action="{{ route('booth.inventory.update_par', [$booth, $st]) }}" class="inline-flex items-center gap-1">
                                        @csrf
                                        @method('PUT')
                                        <input type="hidden" name="unit_id" value="{{ $st->ingredient->base_unit_id }}">
                                        <input type="number" step="1" min="0" name="target_par_level"
                                               value="{{ round($st->target_par_level_base, 2) }}"
                                               inputmode="numeric" class="min-h-[40px] w-20 rounded-lg border border-slate-200 px-2 text-right text-xs tabular-nums whitespace-nowrap">
                                        <span class="text-[10px] text-slate-400">{{ $st->ingredient->baseUnit->symbol }}</span>
                                        <button type="submit" class="min-h-[40px] rounded-lg bg-slate-100 px-3 text-[11px] font-semibold hover:bg-slate-200">Simpan</button>
                                    </form>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{-- Kartu stok (mobile) --}}
        <div class="divide-y divide-slate-100 md:hidden">
            @foreach($stocks as $st)
                <div class="space-y-2 px-4 py-3 {{ $st->needs_restock ? 'bg-amber-50/50' : '' }}">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="truncate text-sm font-bold text-slate-900">{{ $st->ingredient->name }}</div>
                            <div class="text-[11px] text-slate-500">{{ $st->ingredient->sku }}</div>
                        </div>
                        <div class="text-right tabular-nums whitespace-nowrap">
                            <div class="text-sm font-black {{ $st->needs_restock ? 'text-amber-700' : 'text-emerald-700' }}">{{ $st->current_display }}</div>
                            <div class="text-[10px] text-slate-400">Par {{ $st->par_display }}</div>
                        </div>
                    </div>
                    <div class="grid grid-cols-3 gap-2 text-[11px] tabular-nums whitespace-nowrap">
                        <div class="rounded-lg bg-slate-50 px-2 py-1.5"><div class="text-[10px] uppercase text-slate-400">Kurang</div><div class="font-semibold {{ $st->needs_restock ? 'text-rose-600' : 'text-slate-400' }}">{{ $st->needed_display }}</div></div>
                        <div class="rounded-lg bg-slate-50 px-2 py-1.5"><div class="text-[10px] uppercase text-slate-400">Saran AI</div><div class="font-semibold text-emerald-700">{{ $st->ai_suggested_display ?? '-' }}</div></div>
                        <div class="rounded-lg bg-slate-50 px-2 py-1.5"><div class="text-[10px] uppercase text-slate-400">Gudang</div><div class="font-semibold text-slate-700">{{ $st->warehouse_display }}</div></div>
                    </div>
                    @if(auth()->user()->isOwner())
                        <form method="POST" action="{{ route('booth.inventory.update_par', [$booth, $st]) }}" class="flex items-center gap-2">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="unit_id" value="{{ $st->ingredient->base_unit_id }}">
                            <label class="text-[11px] font-semibold text-slate-500">Par</label>
                            <input type="number" step="1" min="0" name="target_par_level" value="{{ round($st->target_par_level_base, 2) }}" inputmode="numeric"
                                   class="min-h-[44px] w-24 rounded-xl border border-slate-200 px-3 text-right text-base tabular-nums whitespace-nowrap">
                            <span class="text-[11px] text-slate-400">{{ $st->ingredient->baseUnit->symbol }}</span>
                            <button type="submit" class="ml-auto min-h-[44px] rounded-xl bg-slate-100 px-4 text-xs font-bold hover:bg-slate-200 active:scale-95">Simpan</button>
                        </form>
                    @endif
                </div>
            @endforeach
        </div>
    </div>


    </div>

    @if($boothPermissions['can_restock'])
    <div x-show="tab === 'opname'" x-cloak class="space-y-4" x-data="stockOpname(@js($opnameRows))">
        <div class="rounded-2xl border border-amber-200 bg-amber-50/60 px-4 py-3 text-xs text-amber-900">
            Isi <strong>hasil hitung fisik</strong> hanya untuk bahan yang dicek. Stok sistem akan disesuaikan dan selisihnya tercatat sebagai biaya susut pada rekap harian (mengurangi laba bersih).
        </div>

        <form method="POST" action="{{ route('booth.inventory.opname', $booth) }}" class="rounded-2xl border border-slate-200 bg-white shadow-2xs">
            @csrf
            <div class="flex flex-col gap-2 border-b border-slate-100 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-center gap-2 text-sm">
                    <label for="opname_date" class="text-xs font-semibold text-slate-600">Tanggal Opname</label>
                    <input id="opname_date" type="date" name="opname_date" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}"
                           class="min-h-[44px] rounded-xl border border-slate-200 px-3 text-base tabular-nums whitespace-nowrap sm:text-sm">
                </div>
                <div class="text-xs text-slate-500">Dihitung: <span class="font-bold tabular-nums whitespace-nowrap text-slate-800" x-text="filledCount()"></span> bahan</div>
            </div>

            {{-- Pencarian bahan cepat (rusak / kurang / tidak cocok → langsung catat hitungan) --}}
            <div class="sticky top-[9.6rem] z-10 border-b border-slate-100 bg-white/95 px-4 py-2.5 backdrop-blur sm:top-[7.6rem]">
                <div class="relative">
                    <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M21 21l-5.2-5.2m0 0A7.5 7.5 0 105.2 5.2a7.5 7.5 0 0010.6 10.6z"/></svg>
                    <input type="search" x-model.debounce.100ms="search" placeholder="Cari bahan yang mau dihitung…" enterkeyhint="search" aria-label="Cari bahan opname"
                           class="min-h-[46px] w-full rounded-xl border border-slate-200 bg-slate-50 pl-9 pr-3 text-base focus:bg-white sm:text-sm">
                </div>
                <div class="mt-1.5 flex items-center justify-between text-[11px] text-slate-500">
                    <span>Menampilkan <strong class="tabular-nums text-slate-700" x-text="visibleCount()"></strong> dari <strong class="tabular-nums text-slate-700" x-text="rows.length"></strong> bahan</span>
                    <button type="button" x-show="search" x-cloak @click="search = ''" data-compact class="font-semibold text-amber-700 hover:underline">Hapus pencarian</button>
                </div>
            </div>

            {{-- Header kolom (md+) --}}
            <div class="hidden grid-cols-12 gap-2 border-b border-slate-100 px-4 py-2 text-[11px] font-bold uppercase tracking-wider text-slate-500 md:grid">
                <div class="col-span-3">Bahan · Stok Sistem</div>
                <div class="col-span-2">Stok Fisik</div>
                <div class="col-span-1">Satuan</div>
                <div class="col-span-2 text-right">Selisih</div>
                <div class="col-span-4">Alasan</div>
            </div>

            <div class="divide-y divide-slate-100">
                <template x-for="(row, i) in rows" :key="row.ingredient_id">
                    <div x-show="matches(row)" class="grid grid-cols-12 items-center gap-2 px-4 py-3" :class="isFilled(row) ? 'bg-amber-50/30' : ''">
                        <div class="col-span-12 md:col-span-3">
                            <div class="text-sm font-bold text-slate-900" x-text="row.name"></div>
                            <div class="text-[11px] text-slate-500">Sistem: <span class="font-semibold tabular-nums whitespace-nowrap text-slate-700" x-text="row.system_display"></span></div>
                        </div>
                        <div class="col-span-7 md:col-span-2">
                            <input type="number" step="0.01" min="0" inputmode="decimal" x-model="row.actual" placeholder="Hitung fisik"
                                   class="min-h-[48px] w-full rounded-xl border border-slate-200 px-3 text-base font-semibold tabular-nums focus:border-amber-500 focus:outline-none md:min-h-[44px] md:text-sm">
                        </div>
                        <div class="col-span-5 md:col-span-1">
                            <select x-model.number="row.unit_id" class="min-h-[48px] w-full rounded-xl border border-slate-200 px-2 text-base md:min-h-[44px] md:text-sm">
                                <template x-for="u in row.units" :key="u.id">
                                    <option :value="u.id" x-text="u.symbol" :selected="u.id === row.unit_id"></option>
                                </template>
                            </select>
                        </div>
                        <div class="col-span-12 text-left tabular-nums whitespace-nowrap md:col-span-2 md:text-right">
                            <template x-if="isFilled(row)">
                                <div class="flex items-baseline justify-between gap-2 md:block">
                                    <span class="text-[11px] text-slate-500 md:hidden">Selisih</span>
                                    <span>
                                        <span class="text-sm font-bold" :class="diff(row) < -0.00005 ? 'text-rose-600' : (diff(row) > 0.00005 ? 'text-emerald-600' : 'text-slate-500')" x-text="fmtDiff(row)"></span>
                                        <span class="ml-1 text-[11px] md:ml-0 md:block" :class="cost(row) > 0 ? 'text-rose-500' : 'text-slate-400'" x-text="fmtCost(row)"></span>
                                    </span>
                                </div>
                            </template>
                            <template x-if="!isFilled(row)"><span class="hidden text-slate-300 md:inline">—</span></template>
                        </div>
                        <div class="col-span-12 md:col-span-4">
                            <input type="text" x-model="row.reason" maxlength="150" list="opname-reasons" placeholder="Alasan (mis. tumpah)"
                                   class="min-h-[44px] w-full rounded-xl border border-slate-200 px-3 text-base sm:text-sm">
                        </div>
                        <template x-if="isFilled(row)">
                            <div class="hidden">
                                <input type="hidden" :name="`items[${i}][ingredient_id]`" :value="row.ingredient_id">
                                <input type="hidden" :name="`items[${i}][actual_quantity]`" :value="row.actual">
                                <input type="hidden" :name="`items[${i}][unit_id]`" :value="row.unit_id">
                                <input type="hidden" :name="`items[${i}][reason]`" :value="row.reason">
                            </div>
                        </template>
                    </div>
                </template>
                <div x-show="visibleCount() === 0" x-cloak class="px-4 py-10 text-center text-sm text-slate-500">Tidak ada bahan yang cocok dengan “<span x-text="search"></span>”.</div>
            </div>
            <datalist id="opname-reasons">
                <option value="Tumpah"></option>
                <option value="Takaran berlebih"></option>
                <option value="Rusak / basi"></option>
                <option value="Salah hitung"></option>
                <option value="Dikonsumsi karyawan"></option>
            </datalist>

            <div class="flex flex-col gap-3 border-t border-slate-100 px-4 py-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="text-sm">
                    <span class="text-xs text-slate-500">Estimasi dampak biaya:</span>
                    <span class="ml-1 text-base font-black tabular-nums whitespace-nowrap" :class="totalCost() > 0 ? 'text-rose-600' : 'text-emerald-600'" x-text="fmtMoney(totalCost())"></span>
                </div>
                <button type="submit" :disabled="filledCount() === 0"
                        class="min-h-[52px] rounded-xl bg-amber-600 px-6 text-sm font-bold text-white transition hover:bg-amber-700 active:scale-95 disabled:cursor-not-allowed disabled:opacity-40">
                    Simpan Hasil Opname
                </button>
            </div>
        </form>

    {{-- Riwayat Stok Opname terbaru --}}
    @if($recentOpnames->isNotEmpty())
        <div class="rounded-2xl border border-slate-200 bg-white shadow-2xs overflow-hidden">
            <div class="px-5 py-3 border-b border-slate-100">
                <h2 class="text-base sm:text-lg font-bold text-slate-900">Riwayat Stok Opname Terbaru</h2>
                <p class="text-xs text-slate-500">Selisih negatif = susut/kerugian (mengurangi laba bersih), positif = surplus.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="sticky-first-col min-w-full text-sm">
                    <thead class="bg-slate-50 text-[11px] uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-4 py-2 text-left">Tanggal</th>
                            <th class="px-4 py-2 text-left">Bahan</th>
                            <th class="px-4 py-2 text-right">Selisih</th>
                            <th class="px-4 py-2 text-right">Dampak Biaya</th>
                            <th class="px-4 py-2 text-left">Alasan</th>
                            <th class="px-4 py-2 text-left">Petugas</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($recentOpnames as $o)
                            @php $v = (float) $o->variance_base; @endphp
                            <tr>
                                <td class="px-4 py-2 text-slate-600 tabular-nums whitespace-nowrap">{{ $o->opname_date->translatedFormat('d M Y') }}</td>
                                <td class="px-4 py-2 font-semibold text-slate-800">{{ $o->ingredient->name }}</td>
                                <td class="px-4 py-2 text-right tabular-nums whitespace-nowrap font-semibold {{ $v < 0 ? 'text-rose-600' : ($v > 0 ? 'text-emerald-600' : 'text-slate-500') }}">
                                    {{ $v > 0 ? '+' : ($v < 0 ? '−' : '') }}{{ $o->variance_display }}
                                </td>
                                <td class="px-4 py-2 text-right tabular-nums whitespace-nowrap {{ (float) $o->variance_cost > 0 ? 'text-rose-600' : 'text-slate-600' }}">
                                    Rp {{ number_format((float) $o->variance_cost, 0, ',', '.') }}
                                </td>
                                <td class="px-4 py-2 text-slate-500">{{ $o->reason ?: '—' }}</td>
                                <td class="px-4 py-2 text-slate-500">{{ $o->recorder?->name }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif



    </div>
    <script>
        function stockOpname(initial) {
            return {
                rows: initial.map(r => ({ ...r, actual: '', unit_id: r.default_unit_id ?? (r.units[0]?.id ?? null), reason: '' })),
                search: '',
                matches(row) { const q = this.search.trim().toLowerCase(); return !q || String(row.name).toLowerCase().includes(q); },
                visibleCount() { return this.rows.filter(r => this.matches(r)).length; },
                isFilled(row) { return row.actual !== '' && row.actual !== null && !isNaN(parseFloat(row.actual)); },
                factor(row) { const u = row.units.find(x => x.id === Number(row.unit_id)); return u ? u.factor : 1; },
                diff(row) { return Math.round((parseFloat(row.actual) * this.factor(row) - row.system_base) * 10000) / 10000; },
                cost(row) { return Math.round(-this.diff(row) * row.unit_cost * 100) / 100; },
                filledCount() { return this.rows.filter(r => this.isFilled(r)).length; },
                totalCost() { return this.rows.filter(r => this.isFilled(r)).reduce((s, r) => s + this.cost(r), 0); },
                fmtDiff(row) { const d = this.diff(row); return (d > 0 ? '+' : (d < 0 ? '−' : '')) + Math.abs(d).toLocaleString('id-ID', { maximumFractionDigits: 2 }) + ' ' + row.base_symbol; },
                fmtCost(row) { return this.fmtMoney(this.cost(row)); },
                fmtMoney(v) { return (v < 0 ? '−' : '') + 'Rp ' + Math.abs(Math.round(v)).toLocaleString('id-ID'); },
            };
        }
    </script>

    @endif

    <div x-show="tab === 'ready'" x-cloak class="space-y-4">
    {{-- Ready-Batch Cooking / Prep Section --}}
    @if($readyBatchMenus->isNotEmpty())
        <div class="rounded-2xl border border-amber-200 bg-gradient-to-br from-amber-50/60 to-white p-4 shadow-2xs space-y-3 sm:p-5">
            <div>
                <h2 class="text-base sm:text-lg font-bold text-slate-900">Produksi / Masak Ready-Batch</h2>
                <p class="text-xs text-slate-500">Memasak batch otomatis memotong bahan mentah di stok booth dan menambah porsi siap saji di POS.</p>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                @foreach($readyBatchMenus as $rm)
                    <div class="rounded-xl border border-amber-200 bg-white p-4 space-y-3">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <div class="text-sm font-bold text-slate-900">{{ $rm->name }}</div>
                                <div class="text-[11px] text-slate-500">{{ $rm->sku }}</div>
                            </div>
                            <span class="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-bold text-amber-800 tabular-nums whitespace-nowrap">
                                Ready: {{ $rm->ready_portions }} porsi
                            </span>
                        </div>
                        @if($boothPermissions['can_restock'])
                            <form method="POST" action="{{ route('booth.inventory.prep_batch', $booth) }}" class="flex items-center gap-2">
                                @csrf
                                <input type="hidden" name="menu_id" value="{{ $rm->id }}">
                                <input type="number" name="portions" min="1" value="10" required
                                       inputmode="numeric" class="min-h-[44px] w-24 rounded-xl border border-slate-200 px-3 text-base font-bold tabular-nums sm:text-sm">
                                <button type="submit" class="min-h-[44px] flex-1 rounded-xl bg-amber-500 text-xs font-bold text-white transition hover:bg-amber-600 active:scale-95">
                                    Masak / Prep Batch
                                </button>
                            </form>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    @endif


        @if($readyBatchMenus->isEmpty())
            <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500">Booth ini belum memiliki menu bertipe Ready-Batch.</div>
        @endif
    </div>

    {{-- Modal: Manual Restock --}}
    <x-modal show="manualModal" panel="w-full max-w-md rounded-2xl bg-white p-4 shadow-2xl sm:p-6">
            <h3 class="text-base sm:text-lg font-bold text-slate-900 mb-3">Restock Manual dari Gudang Utama</h3>
            <form method="POST" action="{{ route('booth.inventory.manual_restock', $booth) }}" class="space-y-3 text-sm">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Pilih Bahan</label>
                    <select name="ingredient_id" class="w-full rounded-xl border border-slate-200 px-3 py-2">
                        @foreach($ingredients as $ing)
                            <option value="{{ $ing->id }}">{{ $ing->name }} (Dasar: {{ $ing->baseUnit->symbol }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Jumlah</label>
                        <input type="number" step="0.01" name="quantity" required class="w-full rounded-xl border border-slate-200 px-3 py-2 tabular-nums">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Satuan</label>
                        <select name="unit_id" class="w-full rounded-xl border border-slate-200 px-3 py-2">
                            @foreach($units as $u)
                                <option value="{{ $u->id }}">{{ $u->name }} ({{ $u->symbol }})</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Catatan</label>
                    <input type="text" name="reference_note" placeholder="Tambahan stok siang" class="w-full rounded-xl border border-slate-200 px-3 py-2">
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="manualModal = false" class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold">Batal</button>
                    <button type="submit" class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-bold text-white">Kirim ke Booth</button>
                </div>
            </form>
        </x-modal>

    {{-- Modal: Return Stock --}}
    <x-modal show="returnModal" panel="w-full max-w-md rounded-2xl bg-white p-4 shadow-2xl sm:p-6">
            <h3 class="text-base sm:text-lg font-bold text-slate-900 mb-3">Retur Stok ke Gudang Utama</h3>
            <form method="POST" action="{{ route('booth.inventory.return_stock', $booth) }}" class="space-y-3 text-sm">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Pilih Bahan</label>
                    <select name="ingredient_id" class="w-full rounded-xl border border-slate-200 px-3 py-2">
                        @foreach($ingredients as $ing)
                            <option value="{{ $ing->id }}">{{ $ing->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Jumlah Retur</label>
                        <input type="number" step="0.01" name="quantity" required class="w-full rounded-xl border border-slate-200 px-3 py-2 tabular-nums">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Satuan</label>
                        <select name="unit_id" class="w-full rounded-xl border border-slate-200 px-3 py-2">
                            @foreach($units as $u)
                                <option value="{{ $u->id }}">{{ $u->name }} ({{ $u->symbol }})</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Alasan Retur</label>
                    <input type="text" name="reference_note" placeholder="Kelebihan stok akhir shift" class="w-full rounded-xl border border-slate-200 px-3 py-2">
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="returnModal = false" class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold">Batal</button>
                    <button type="submit" class="rounded-xl bg-slate-900 px-4 py-2 text-xs font-bold text-white">Proses Retur</button>
                </div>
            </form>
        </x-modal>
</div>
@endsection
