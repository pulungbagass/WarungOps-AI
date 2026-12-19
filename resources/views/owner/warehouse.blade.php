@extends('layouts.app')
@section('title', 'Gudang Utama & Multi-Satuan')
@section('page_key', 'owner-warehouse')

@section('content')
@php
    $typeLabels = ['raw_material' => 'Bahan Baku', 'retail_goods' => 'Barang Retail', 'addon_item' => 'Item Add-On'];
    $rowsJson = $ingredients->map(function ($ing) use ($typeLabels) {
        $stock = (float) $ing->warehouse_stock_base;
        $min = (float) $ing->min_warehouse_alert;

        return [
            'id' => $ing->id,
            'sku' => $ing->sku,
            'name' => $ing->name,
            'item_type' => $ing->item_type,
            'type_label' => $typeLabels[$ing->item_type] ?? $ing->item_type,
            'base_unit_id' => $ing->base_unit_id,
            'display_unit_id' => $ing->display_unit_id,
            'base_symbol' => $ing->baseUnit->symbol,
            'stock_base' => $stock,
            'stock_display' => $ing->warehouse_display,
            'stock_raw' => number_format($stock, 0, ',', '.'),
            'alert_display' => $ing->alert_display,
            'is_low' => $stock <= $min,
            'cost' => number_format($ing->avg_cost_per_base_unit, 2, ',', '.'),
            'addon_price' => number_format($ing->default_addon_price, 0, ',', '.'),
            'conversions' => $ing->unitConversions->map(fn ($c) => '1 '.$c->fromUnit->symbol.' = '.rtrim(rtrim(number_format($c->conversion_factor, 2, ',', '.'), '0'), ',').' '.$ing->baseUnit->symbol)->values()->all(),
        ];
    })->values();
    $unitsJson = $units->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'symbol' => $u->symbol, 'category' => $u->category, 'is_base' => (bool) $u->is_base_unit])->values();
@endphp
<div class="space-y-5 sm:space-y-6" x-data="warehousePage({ rows: @js($rowsJson), units: @js($unitsJson), movementsUrl: '{{ route('owner.warehouse.movements') }}' })">
    <div data-section class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="min-w-0">
            <h1 class="text-xl font-bold tracking-tight text-slate-900 sm:text-2xl lg:text-3xl">Gudang Utama & Konversi Multi-Satuan</h1>
            <p class="text-xs text-slate-500 sm:text-sm">1 Gudang Pusat untuk seluruh booth. Pembelian masuk otomatis menghitung harga modal rata-rata & HPP resep.</p>
        </div>
        <button type="button" @click="openAdd()"
            class="inline-flex min-h-[48px] w-full items-center justify-center gap-2 rounded-xl bg-emerald-600 px-4 text-sm font-bold text-white shadow-xs transition hover:bg-emerald-700 active:scale-95 sm:min-h-[44px] sm:w-auto">
            + Tambah Bahan / Barang
        </button>
    </div>

    {{-- ═════════ Tabel SKU & Bahan ═════════ --}}
    <div data-section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xs">
        <div class="space-y-2.5 border-b border-slate-100 p-3 sm:p-4">
            <div class="relative">
                <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M21 21l-5.2-5.2m0 0A7.5 7.5 0 105.2 5.2a7.5 7.5 0 0010.6 10.6z"/></svg>
                <input type="search" x-model.debounce.120ms="q" placeholder="Cari SKU atau nama bahan…" enterkeyhint="search" aria-label="Cari SKU atau nama bahan"
                       class="min-h-[44px] w-full rounded-xl border border-slate-200 bg-slate-50 pl-9 pr-3 text-base focus:bg-white sm:text-sm">
            </div>
            <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                <label class="block">
                    <span class="mb-1 block text-[10px] font-bold uppercase tracking-wider text-slate-400">Kategori / Tipe</span>
                    <select x-model="typeFilter" class="min-h-[40px] w-full rounded-xl border border-slate-200 bg-white px-2 text-xs sm:min-h-[44px] sm:px-2.5 sm:text-sm">
                        <option value="">Semua</option>
                        <option value="raw_material">Bahan Baku</option>
                        <option value="retail_goods">Barang Retail</option>
                        <option value="addon_item">Add-On</option>
                    </select>
                </label>
                <label class="block">
                    <span class="mb-1 block text-[10px] font-bold uppercase tracking-wider text-slate-400">Status Stok</span>
                    <select x-model="statusFilter" class="min-h-[40px] w-full rounded-xl border border-slate-200 bg-white px-2 text-xs sm:min-h-[44px] sm:px-2.5 sm:text-sm">
                        <option value="">Semua</option>
                        <option value="low">Kritis</option>
                        <option value="ok">Aman</option>
                    </select>
                </label>
                <label class="col-span-2 block sm:col-span-1">
                    <span class="mb-1 block text-[10px] font-bold uppercase tracking-wider text-slate-400">Urutan Pasokan</span>
                    <select x-model="sort" class="min-h-[40px] w-full rounded-xl border border-slate-200 bg-white px-2 text-xs sm:min-h-[44px] sm:px-2.5 sm:text-sm">
                        <option value="name">Nama A → Z</option>
                        <option value="stock_asc">Stok Terkecil → Terbesar</option>
                        <option value="stock_desc">Stok Terbesar → Terkecil</option>
                    </select>
                </label>
            </div>
            <div class="flex items-center justify-between text-[11px] text-slate-500">
                <span>Menampilkan <strong class="tabular-nums text-slate-800" x-text="filtered.length"></strong> dari <strong class="tabular-nums text-slate-800" x-text="rows.length"></strong> item</span>
                <button type="button" x-show="hasFilter" x-cloak @click="resetFilters()" data-compact class="font-semibold text-emerald-700 hover:underline">Reset filter</button>
            </div>
        </div>

        {{-- Tabel (tablet/desktop) — header lengket --}}
        <div class="table-sticky-wrap hidden md:block">
            <table class="table-sticky sticky-first-col w-full text-xs lg:text-sm">
                <thead class="sticky top-0 z-10 bg-slate-50/95 text-left text-[11px] font-bold uppercase tracking-wider text-slate-500 backdrop-blur">
                    <tr>
                        <th class="sticky top-0 z-10 px-4 py-3">SKU & Nama Bahan</th>
                        <th class="sticky top-0 z-10 px-4 py-3">Tipe</th>
                        <th class="sticky top-0 z-10 px-4 py-3 text-right">Stok Gudang</th>
                        <th class="sticky top-0 z-10 px-4 py-3 text-right">Modal / Unit Dasar</th>
                        <th class="sticky top-0 z-10 px-4 py-3 text-right">Harga Add-On (+)</th>
                        <th class="sticky top-0 z-10 px-4 py-3">Konversi Khusus</th>
                        <th class="sticky top-0 z-10 px-4 py-3 text-right">Aksi Cepat</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <template x-for="r in filtered" :key="r.id">
                        <tr class="hover:bg-slate-50/80">
                            <td class="min-w-[14rem] max-w-[20rem] px-4 py-3">
                                <div class="text-xs lg:text-sm font-bold leading-snug text-slate-900 break-words" x-text="r.name"></div>
                                <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                    <span class="inline-flex items-center rounded-md bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] font-semibold tracking-tight text-slate-600" x-text="r.sku"></span>
                                    <span class="text-[11px] font-medium text-slate-400" x-text="'Dasar: ' + r.base_symbol"></span>
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <span class="inline-flex whitespace-nowrap rounded-full px-2 py-0.5 text-[11px] font-semibold" :class="typeClass(r.item_type)" x-text="r.type_label"></span>
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums whitespace-nowrap">
                                <span class="font-bold" :class="r.is_low ? 'text-rose-600' : 'text-slate-900'" x-text="r.stock_display"></span>
                                <span x-show="r.is_low" class="ml-1 rounded bg-rose-50 px-1 text-[9px] font-bold uppercase text-rose-600">Kritis</span>
                                <div class="text-[10px] text-slate-400" x-text="'(' + r.stock_raw + ' ' + r.base_symbol + ') · Min ' + r.alert_display"></div>
                            </td>
                            <td class="px-4 py-3 text-right font-semibold tabular-nums whitespace-nowrap text-slate-800">Rp <span x-text="r.cost"></span><span class="text-[10px] text-slate-400" x-text="'/' + r.base_symbol"></span></td>
                            <td class="px-4 py-3 text-right font-semibold tabular-nums whitespace-nowrap text-emerald-700">Rp <span x-text="r.addon_price"></span></td>
                            <td class="px-4 py-3 text-xs text-slate-600">
                                <template x-for="c in r.conversions" :key="c"><span class="mb-0.5 mr-1 inline-block whitespace-nowrap rounded bg-slate-100 px-1.5 py-0.5 text-[11px] font-medium tabular-nums" x-text="c"></span></template>
                                <span x-show="r.conversions.length === 0" class="text-[11px] text-slate-400">Standar SI</span>
                            </td>
                            <td class="space-x-1 whitespace-nowrap px-4 py-3 text-right">
                                <button type="button" @click="openPurchase(r)" class="min-h-[40px] rounded-lg bg-emerald-50 px-3 text-xs font-bold text-emerald-700 transition hover:bg-emerald-100 active:scale-95">+ Beli Masuk</button>
                                <button type="button" @click="openAdjust(r)" class="min-h-[40px] rounded-lg bg-amber-50 px-3 text-xs font-semibold text-amber-700 transition hover:bg-amber-100 active:scale-95">Koreksi</button>
                                <button type="button" @click="openConv(r)" class="min-h-[40px] rounded-lg bg-slate-100 px-3 text-xs font-semibold text-slate-700 transition hover:bg-slate-200 active:scale-95">Satuan</button>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        {{-- Kartu (mobile) --}}
        <div class="divide-y divide-slate-100 md:hidden">
            <template x-for="r in filtered" :key="'m' + r.id">
                <div class="space-y-3 px-3.5 py-3.5" :class="r.is_low ? 'bg-rose-50/40' : ''">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0 flex-1">
                            <div class="text-[15px] font-extrabold leading-snug tracking-tight text-slate-900 break-words" x-text="r.name"></div>
                            <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                <span class="inline-flex items-center rounded-md bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] font-semibold tracking-tight text-slate-600" x-text="r.sku"></span>
                                <span class="text-[11px] font-medium text-slate-400" x-text="'Dasar: ' + r.base_symbol"></span>
                                <span class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-semibold" :class="typeClass(r.item_type)" x-text="r.type_label"></span>
                            </div>
                        </div>
                        <div class="shrink-0 text-right tabular-nums whitespace-nowrap">
                            <div class="text-base font-black tracking-tight" :class="r.is_low ? 'text-rose-600' : 'text-slate-900'" x-text="r.stock_display"></div>
                            <div class="mt-0.5 text-[10px] font-medium text-slate-400" x-text="'Min ' + r.alert_display"></div>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-2 tabular-nums whitespace-nowrap">
                        <div class="rounded-lg bg-slate-50 px-2.5 py-1.5">
                            <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-400" x-text="'Modal / ' + r.base_symbol"></div>
                            <div class="mt-0.5 text-xs font-bold text-slate-800">Rp <span x-text="r.cost"></span></div>
                        </div>
                        <div class="rounded-lg bg-slate-50 px-2.5 py-1.5">
                            <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">Harga Add-On</div>
                            <div class="mt-0.5 text-xs font-bold text-emerald-700">Rp <span x-text="r.addon_price"></span></div>
                        </div>
                    </div>
                    <div x-show="r.conversions.length" class="flex flex-wrap gap-1">
                        <template x-for="c in r.conversions" :key="c"><span class="rounded bg-slate-100 px-1.5 py-0.5 text-[11px] font-medium tabular-nums text-slate-600" x-text="c"></span></template>
                    </div>
                    <div class="grid grid-cols-3 gap-2">
                        <button type="button" @click="openPurchase(r)" class="min-h-[44px] rounded-xl bg-emerald-50 text-xs font-bold text-emerald-700 active:scale-95">+ Beli</button>
                        <button type="button" @click="openAdjust(r)" class="min-h-[44px] rounded-xl bg-amber-50 text-xs font-semibold text-amber-700 active:scale-95">Koreksi</button>
                        <button type="button" @click="openConv(r)" class="min-h-[44px] rounded-xl bg-slate-100 text-xs font-semibold text-slate-700 active:scale-95">Satuan</button>
                    </div>
                </div>
            </template>
        </div>

        <div x-show="filtered.length === 0" x-cloak class="px-4 py-12 text-center">
            <div class="text-sm font-semibold text-slate-700" x-text="rows.length === 0 ? 'Gudang masih kosong.' : 'Tidak ada bahan yang cocok.'"></div>
            <p class="mt-1 text-xs text-slate-500" x-text="rows.length === 0 ? 'Klik “+ Tambah Bahan / Barang” untuk mulai mencatat stok.' : 'Ubah kata kunci atau reset filter untuk melihat semua bahan.'"></p>
        </div>
    </div>

    {{-- ═════════ Mutasi Stok Gudang — hanya pagination 5/10/50 + penghitung (tanpa pencarian/filter) ═════════ --}}
    <div data-section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs sm:p-5">
        <div class="mb-3 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-bold text-slate-900 sm:text-lg">Mutasi Stok Gudang</h2>
                <p class="text-xs tabular-nums text-slate-500" aria-live="polite">
                    <template x-if="mv.loading && mv.total === null"><span>Memuat data mutasi…</span></template>
                    <template x-if="mv.total !== null"><span x-text="mv.total === 0 ? 'Belum ada mutasi tercatat' : `Menampilkan ${mv.from}–${mv.to} dari ${mv.total.toLocaleString('id-ID')} mutasi`"></span></template>
                </p>
            </div>
            <label class="flex items-center gap-2 text-xs font-semibold text-slate-600">
                Baris per halaman
                <select x-model.number="mv.perPage" @change="mvGo(1)" class="min-h-[40px] rounded-lg border border-slate-200 bg-white px-2 text-base tabular-nums sm:text-sm" aria-label="Baris per halaman">
                    <option value="5">5</option>
                    <option value="10">10</option>
                    <option value="50">50</option>
                </select>
            </label>
        </div>

        <div class="relative" :class="mv.loading && mv.total !== null ? 'opacity-60 transition-opacity' : ''">
            {{-- Skeleton --}}
            <div x-show="mv.loading && mv.total === null" class="space-y-2" aria-hidden="true">
                <template x-for="n in 5" :key="n"><div class="flex items-center gap-3 py-2"><div class="sk h-4 w-16 rounded-lg"></div><div class="sk h-4 flex-1 rounded-lg"></div><div class="sk h-4 w-20 rounded-lg"></div></div></template>
            </div>

            <div x-show="mv.error" x-cloak class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-center text-xs text-rose-800">
                Gagal memuat mutasi stok. <button type="button" @click="mvGo(mv.page)" class="font-bold underline">Coba lagi</button>
            </div>

            <div class="hidden overflow-x-auto md:block" x-show="mv.rows.length">
                <table class="w-full text-xs">
                    <thead>
                        <tr class="border-b border-slate-200 text-left text-[11px] font-semibold uppercase text-slate-500">
                            <th class="py-2">Waktu</th><th class="py-2">Bahan</th><th class="py-2">Tipe</th><th class="py-2">Booth</th>
                            <th class="py-2 text-right">Qty Dasar</th><th class="py-2 pl-3">Catatan</th><th class="py-2">Oleh</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 tabular-nums">
                        <template x-for="m in mv.rows" :key="m.id">
                            <tr>
                                <td class="whitespace-nowrap py-2 text-slate-500" x-text="m.time"></td>
                                <td class="py-2 font-semibold text-slate-800" x-text="m.ingredient"></td>
                                <td class="py-2"><span class="rounded-full px-2 py-0.5 text-[10px] font-bold" :class="m.is_in ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-800'" x-text="m.type"></span></td>
                                <td class="py-2 text-slate-600" x-text="m.booth"></td>
                                <td class="whitespace-nowrap py-2 text-right font-bold" :class="m.is_in ? 'text-emerald-700' : 'text-rose-600'" x-text="m.qty_label"></td>
                                <td class="py-2 pl-3 text-slate-600" x-text="m.note"></td>
                                <td class="py-2 text-slate-500" x-text="m.user"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
            <div class="divide-y divide-slate-100 md:hidden" x-show="mv.rows.length">
                <template x-for="m in mv.rows" :key="'m' + m.id">
                    <div class="flex items-start justify-between gap-3 py-2.5">
                        <div class="min-w-0">
                            <div class="truncate text-sm font-semibold text-slate-800" x-text="m.ingredient"></div>
                            <div class="text-[11px] text-slate-500" x-text="m.time + ' · ' + m.booth + ' · ' + (m.user || '')"></div>
                            <div class="mt-0.5 text-[11px] text-slate-500" x-show="m.note" x-text="m.note"></div>
                        </div>
                        <div class="shrink-0 space-y-0.5 text-right tabular-nums whitespace-nowrap">
                            <div class="text-sm font-bold" :class="m.is_in ? 'text-emerald-700' : 'text-rose-600'" x-text="m.qty_label"></div>
                            <span class="rounded-full px-2 py-0.5 text-[10px] font-bold" :class="m.is_in ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-800'" x-text="m.type"></span>
                        </div>
                    </div>
                </template>
            </div>
            <div x-show="!mv.loading && !mv.error && mv.total === 0" x-cloak class="py-8 text-center text-sm text-slate-500">Belum ada mutasi stok gudang.</div>
        </div>

        <div class="mt-3 flex flex-col gap-2 border-t border-slate-100 pt-3 sm:flex-row sm:items-center sm:justify-between" x-show="mv.total > 0" x-cloak>
            <span class="text-xs tabular-nums text-slate-500" x-text="`Halaman ${mv.page} dari ${mv.lastPage}`"></span>
            <div class="grid grid-cols-2 gap-2 sm:flex">
                <button type="button" @click="mvGo(mv.page - 1)" :disabled="mv.page <= 1 || mv.loading" class="min-h-[44px] rounded-xl border border-slate-200 px-4 text-xs font-bold text-slate-700 hover:bg-slate-50 disabled:opacity-40">← Sebelumnya</button>
                <button type="button" @click="mvGo(mv.page + 1)" :disabled="mv.page >= mv.lastPage || mv.loading" class="min-h-[44px] rounded-xl border border-slate-200 px-4 text-xs font-bold text-slate-700 hover:bg-slate-50 disabled:opacity-40">Berikutnya →</button>
            </div>
        </div>
    </div>

    {{-- ═════════ Modal: Tambah Bahan Baru (label dinamis · tooltip · konversi live) ═════════ --}}
    <x-modal show="addModal" panel="w-full max-w-xl rounded-2xl bg-white p-4 shadow-2xl sm:p-6" label="Tambah bahan baru">
        <div class="mb-4 flex items-center justify-between">
            <h3 class="text-base font-bold text-slate-900 sm:text-lg">Tambah Bahan / Barang Gudang</h3>
            <button type="button" @click="addModal = false" class="flex h-9 w-9 items-center justify-center rounded-lg text-xl text-slate-400 hover:bg-slate-100 hover:text-slate-700" data-compact aria-label="Tutup">&times;</button>
        </div>
        <form method="POST" action="{{ route('owner.warehouse.ingredients.store') }}" class="space-y-4 text-sm" @submit="onAddSubmit($event)">
            @csrf
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-600">Kode SKU</label>
                    <input type="text" name="sku" required placeholder="BHN-TEPUNG" class="w-full rounded-xl border border-slate-200 px-3 py-2">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-600">Nama Bahan / Barang</label>
                    <input type="text" name="name" required placeholder="Tepung Terigu Protein Sedang" class="w-full rounded-xl border border-slate-200 px-3 py-2">
                </div>
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-600">Tipe Item</label>
                    <select name="item_type" class="w-full rounded-xl border border-slate-200 px-3 py-2">
                        <option value="raw_material">Bahan Baku</option>
                        <option value="addon_item">Item Add-On</option>
                        <option value="retail_goods">Barang Retail</option>
                    </select>
                </div>
                <div>
                    <label class="mb-1 flex items-center text-xs font-semibold text-slate-600">Satuan Dasar (Resep)
                        <x-info-tip label="Info Satuan Dasar">Satuan terkecil yang dipakai di resep & pemotongan stok (mis. gram atau ml). Semua stok dan modal dihitung per satuan ini.</x-info-tip>
                    </label>
                    <select name="base_unit_id" x-model.number="form.baseUnitId" class="w-full rounded-xl border border-slate-200 px-3 py-2">
                        <template x-for="u in baseUnits" :key="u.id"><option :value="u.id" x-text="`${u.name} (${u.symbol})`"></option></template>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-600">Satuan Tampil Gudang</label>
                    <select name="display_unit_id" x-model.number="form.displayUnitId" @change="syncConvFrom()" class="w-full rounded-xl border border-slate-200 px-3 py-2">
                        <template x-for="u in units" :key="u.id"><option :value="u.id" x-text="`${u.name} (${u.symbol})`"></option></template>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <div>
                    <label class="mb-1 flex items-center text-xs font-semibold text-slate-600"><span x-text="`Batas Alert (${baseLabel})`"></span>
                        <x-info-tip label="Info Batas Alert">Jika stok gudang menyentuh angka ini, bahan ditandai “Kritis” dan muncul di peringatan dashboard.</x-info-tip>
                    </label>
                    <input type="number" step="0.01" min="0" name="min_warehouse_alert" value="1000" required class="w-full rounded-xl border border-slate-200 px-3 py-2 tabular-nums">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-600" x-text="`Modal Awal per ${baseSymbol} (Rp)`"></label>
                    <input type="number" step="0.01" min="0" name="avg_cost_per_base_unit" value="0" required class="w-full rounded-xl border border-slate-200 px-3 py-2 tabular-nums">
                </div>
                <div>
                    <label class="mb-1 flex items-center text-xs font-semibold text-slate-600"><span x-text="`Harga Add-On per ${baseSymbol} (Rp)`"></span>
                        <x-info-tip label="Info Harga Add-On">Harga tambahan yang dikenakan kasir saat pelanggan memilih bahan ini sebagai Add-On (+). Isi 0 bila tidak dijual sebagai add-on.</x-info-tip>
                    </label>
                    <input type="number" step="100" min="0" name="default_addon_price" value="0" required class="w-full rounded-xl border border-slate-200 px-3 py-2 tabular-nums">
                </div>
            </div>

            <div class="space-y-2.5 rounded-xl border border-slate-200 bg-slate-50 p-3">
                <div class="flex items-center text-xs font-bold text-slate-700">Konversi Satuan Khusus (Opsional)
                    <x-info-tip label="Info Konversi Satuan">Isi jika kemasan punya isi tidak baku. Contoh: 1 botol sirup = 650 ml. Tanpa ini, sistem memakai konversi standar SI.</x-info-tip>
                </div>
                <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                    <label class="block">
                        <span class="mb-1 block text-[11px] font-semibold text-slate-500">Satuan kemasan</span>
                        <select name="custom_from_unit_id" x-model="form.convFromId" @change="form.convTouched = true" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                            <option value="">-- Tidak Ada --</option>
                            <template x-for="u in units" :key="'c' + u.id"><option :value="String(u.id)" x-text="`${u.name} (${u.symbol})`"></option></template>
                        </select>
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-[11px] font-semibold text-slate-500" x-text="`Isi dalam ${baseSymbol}`"></span>
                        <input type="number" step="0.0001" min="0.0001" name="custom_conversion_factor" x-model="form.convFactor" :disabled="!form.convFromId" :placeholder="`Berapa ${baseSymbol}? (mis. 500)`"
                               class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs tabular-nums disabled:bg-slate-100">
                    </label>
                </div>
                <p class="rounded-lg px-2.5 py-1.5 text-xs font-semibold tabular-nums" :class="convReady ? 'bg-emerald-50 text-emerald-800' : 'bg-white text-slate-500'" x-text="convPreview"></p>
            </div>

            <div>
                <label class="mb-1 block text-xs font-semibold text-slate-600">Deskripsi (Untuk AI Semantic Search)</label>
                <textarea name="description" rows="2" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs" placeholder="Keterangan merk, supplier, atau kegunaan..."></textarea>
            </div>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" @click="addModal = false" class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-600">Batal</button>
                <button type="submit" class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-bold text-white hover:bg-emerald-700">Simpan Bahan</button>
            </div>
        </form>
    </x-modal>

        {{-- Modal: Purchase In --}}
        <x-modal show="purchaseModal" panel="w-full max-w-md rounded-2xl bg-white p-4 shadow-2xl sm:p-6">
                <h3 class="text-base sm:text-lg font-bold text-slate-900 mb-1">Pembelian Stok Masuk</h3>
                <p class="text-xs text-slate-500 mb-4" x-text="activeIngredient?.name"></p>
                <form method="POST" :action="`/owner/warehouse/ingredients/${activeIngredient?.id}/purchase-in`"
                    class="space-y-3 text-sm">
                    @csrf
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Jumlah Beli</label>
                            <input type="number" step="0.01" name="quantity" required
                                class="w-full rounded-xl border border-slate-200 px-3 py-2 tabular-nums">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Satuan Beli</label>
                            <select name="unit_id" class="w-full rounded-xl border border-slate-200 px-3 py-2">
                                @foreach ($units as $u)
                                    <option value="{{ $u->id }}">{{ $u->name }} ({{ $u->symbol }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Total Harga Beli (Rp)</label>
                        <input type="number" step="100" name="total_cost" required placeholder="Contoh: 275000"
                            class="w-full rounded-xl border border-slate-200 px-3 py-2 tabular-nums">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Catatan Nota / Supplier</label>
                        <input type="text" name="reference_note" placeholder="Nota belanja pasar pagi"
                            class="w-full rounded-xl border border-slate-200 px-3 py-2">
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="purchaseModal = false"
                            class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-600">Batal</button>
                        <button type="submit"
                            class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-bold text-white hover:bg-emerald-700">Catat
                            & Update HPP</button>
                    </div>
                </form>
            </x-modal>

        {{-- Modal: Adjust / Waste --}}
        <x-modal show="adjustModal" panel="w-full max-w-md rounded-2xl bg-white p-4 shadow-2xl sm:p-6">
                <h3 class="text-base sm:text-lg font-bold text-slate-900 mb-1">Koreksi / Susut Stok Gudang</h3>
                <p class="text-xs text-slate-500 mb-4" x-text="activeIngredient?.name"></p>
                <form method="POST" :action="`/owner/warehouse/ingredients/${activeIngredient?.id}/adjust`"
                    class="space-y-3 text-sm">
                    @csrf
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Jenis Mutasi</label>
                        <select name="type" class="w-full rounded-xl border border-slate-200 px-3 py-2">
                            <option value="waste">Susut / Basi / Rusak (Mengurangi Stok)</option>
                            <option value="adjustment">Penyesuaian Opname (+/-)</option>
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Jumlah</label>
                            <input type="number" step="0.01" name="quantity" required
                                class="w-full rounded-xl border border-slate-200 px-3 py-2 tabular-nums">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Satuan</label>
                            <select name="unit_id" class="w-full rounded-xl border border-slate-200 px-3 py-2">
                                @foreach ($units as $u)
                                    <option value="{{ $u->id }}">{{ $u->name }} ({{ $u->symbol }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Alasan</label>
                        <input type="text" name="reference_note" required
                            placeholder="Contoh: Sayur layu / selisih opname"
                            class="w-full rounded-xl border border-slate-200 px-3 py-2">
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="adjustModal = false"
                            class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-600">Batal</button>
                        <button type="submit"
                            class="rounded-xl bg-amber-600 px-4 py-2 text-xs font-bold text-white hover:bg-amber-700">Simpan
                            Koreksi</button>
                    </div>
                </form>
            </x-modal>

        {{-- Modal: Custom Unit Conversion --}}
        <x-modal show="convModal" panel="w-full max-w-md rounded-2xl bg-white p-4 shadow-2xl sm:p-6">
                <h3 class="text-base sm:text-lg font-bold text-slate-900 mb-1">Konversi Satuan Khusus</h3>
                <p class="text-xs text-slate-500 mb-4"
                    x-text="`Bahan: ${activeIngredient?.name} (Dasar: ${activeIngredient?.base_symbol})`"></p>
                <form method="POST" :action="`/owner/warehouse/ingredients/${activeIngredient?.id}/conversions`"
                    class="space-y-3 text-sm">
                    @csrf
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">1 Satuan Asal</label>
                        <select name="from_unit_id" x-model="convFrom" class="w-full rounded-xl border border-slate-200 px-3 py-2">
                            @foreach ($units as $u)
                                <option value="{{ $u->id }}">{{ $u->name }} ({{ $u->symbol }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Setara Dengan Berapa Satuan Dasar?</label>
                        <input type="number" step="0.0001" min="0.0001" name="conversion_factor" x-model="convFactor" required placeholder="Contoh: 500"
                            class="w-full rounded-xl border border-slate-200 px-3 py-2 tabular-nums">
                        <p class="mt-1.5 rounded-lg bg-emerald-50 px-2.5 py-1.5 text-[11px] font-semibold tabular-nums text-emerald-800" x-text="convModalPreview()"></p>
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="convModal = false"
                            class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-600">Batal</button>
                        <button type="submit"
                            class="rounded-xl bg-slate-900 px-4 py-2 text-xs font-bold text-white">Simpan Konversi</button>
                    </div>
                </form>
            </x-modal>
</div>
@endsection

@push('scripts')
<script>
    function warehousePage(cfg) {
        return {
            rows: cfg.rows,
            units: cfg.units,
            q: '', typeFilter: '', statusFilter: '', sort: 'name',

            addModal: false, purchaseModal: false, adjustModal: false, convModal: false,
            activeIngredient: null,
            convFrom: '', convFactor: '',

            form: { baseUnitId: null, displayUnitId: null, convFromId: '', convFactor: '', convTouched: false },

            mv: { rows: [], total: null, from: 0, to: 0, page: 1, lastPage: 1, perPage: 10, loading: false, error: false },

            init() {
                const base = this.baseUnits[0];
                this.form.baseUnitId = base ? base.id : null;
                this.form.displayUnitId = base ? base.id : (this.units[0]?.id ?? null);
                this.$watch('form.baseUnitId', () => this.syncConvFrom());
                this.mvGo(1); // hidrasi lazy: skeleton tampil dulu, data mutasi menyusul
            },

            /* ── filter & urutan ── */
            get filtered() {
                const q = this.q.trim().toLowerCase();
                let list = this.rows.filter((r) => {
                    if (q && !(r.name.toLowerCase().includes(q) || r.sku.toLowerCase().includes(q))) return false;
                    if (this.typeFilter && r.item_type !== this.typeFilter) return false;
                    if (this.statusFilter === 'low' && !r.is_low) return false;
                    if (this.statusFilter === 'ok' && r.is_low) return false;
                    return true;
                });
                if (this.sort === 'stock_asc') list = [...list].sort((a, b) => a.stock_base - b.stock_base);
                else if (this.sort === 'stock_desc') list = [...list].sort((a, b) => b.stock_base - a.stock_base);
                else list = [...list].sort((a, b) => a.name.localeCompare(b.name, 'id'));
                return list;
            },
            get hasFilter() { return !!(this.q || this.typeFilter || this.statusFilter || this.sort !== 'name'); },
            resetFilters() { this.q = ''; this.typeFilter = ''; this.statusFilter = ''; this.sort = 'name'; },
            typeClass(t) { return t === 'raw_material' ? 'bg-slate-100 text-slate-700' : (t === 'retail_goods' ? 'bg-sky-50 text-sky-700' : 'bg-amber-50 text-amber-700'); },

            /* ── modal aksi ── */
            openPurchase(r) { this.activeIngredient = r; this.purchaseModal = true; },
            openAdjust(r) { this.activeIngredient = r; this.adjustModal = true; },
            openConv(r) { this.activeIngredient = r; this.convFrom = String(r.display_unit_id); this.convFactor = ''; this.convModal = true; },
            convModalPreview() {
                const f = this.units.find((u) => String(u.id) === String(this.convFrom));
                const val = this.convFactor !== '' && !isNaN(Number(this.convFactor)) ? Number(this.convFactor).toLocaleString('id-ID', { maximumFractionDigits: 4 }) : '(berapa)';
                return `1 ${f ? f.symbol : '…'} = ${val} ${this.activeIngredient?.base_symbol || ''}`;
            },

            /* ── form tambah bahan ── */
            get baseUnits() { return this.units.filter((u) => u.is_base); },
            get baseUnit() { return this.units.find((u) => Number(u.id) === Number(this.form.baseUnitId)); },
            get displayUnit() { return this.units.find((u) => Number(u.id) === Number(this.form.displayUnitId)); },
            get baseSymbol() { return this.baseUnit ? this.baseUnit.symbol : 'satuan dasar'; },
            get baseLabel() { return this.baseUnit ? `${this.baseUnit.name} (${this.baseUnit.symbol})` : 'Satuan Dasar'; },
            get convReady() { return !!(this.form.convFromId && this.form.convFactor !== '' && Number(this.form.convFactor) > 0); },
            get convPreview() {
                const from = this.units.find((u) => String(u.id) === String(this.form.convFromId));
                if (!from) {
                    return this.displayUnit && Number(this.displayUnit.id) !== Number(this.form.baseUnitId)
                        ? `1 ${this.displayUnit.symbol} = (berapa) ${this.baseSymbol}  — pilih satuan kemasan untuk mengisi.`
                        : 'Satuan tampil sama dengan satuan dasar — tidak perlu konversi khusus.';
                }
                const raw = this.form.convFactor;
                const val = raw !== '' && !isNaN(Number(raw)) && Number(raw) > 0 ? Number(raw).toLocaleString('id-ID', { maximumFractionDigits: 4 }) : '(berapa)';
                return `1 ${from.symbol} = ${val} ${this.baseSymbol}`;
            },
            /** Default dropdown konversi mengikuti Satuan Tampil Gudang (tetap bisa diganti manual). */
            syncConvFrom() {
                if (this.form.convTouched) return;
                const sameAsBase = Number(this.form.displayUnitId) === Number(this.form.baseUnitId);
                this.form.convFromId = sameAsBase ? '' : String(this.form.displayUnitId ?? '');
            },
            openAdd() {
                this.form.convTouched = false;
                this.form.convFactor = '';
                this.syncConvFrom();
                this.addModal = true;
            },
            onAddSubmit(e) {
                if (this.form.convFromId && !(Number(this.form.convFactor) > 0)) {
                    e.preventDefault();
                    e.stopImmediatePropagation();
                    window.WarungOps?.toast(`Isi konversi “1 ${this.units.find((u) => String(u.id) === String(this.form.convFromId))?.symbol} = … ${this.baseSymbol}”, atau pilih “-- Tidak Ada --”.`, 'warning');
                }
            },

            /* ── mutasi stok: lazy + paginasi server ── */
            async mvGo(page) {
                page = Math.max(1, Number(page) || 1);
                this.mv.loading = true; this.mv.error = false;
                try {
                    const res = await fetch(`${cfg.movementsUrl}?page=${page}&per_page=${this.mv.perPage}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
                    if (!res.ok) throw new Error('http ' + res.status);
                    const d = await res.json();
                    this.mv.rows = d.data; this.mv.total = d.total; this.mv.from = d.from; this.mv.to = d.to;
                    this.mv.page = d.page; this.mv.lastPage = d.last_page;
                } catch (e) {
                    this.mv.error = true;
                    if (this.mv.total === null) this.mv.total = 0;
                    window.WarungOps?.toast('Gagal memuat mutasi stok gudang.', 'error');
                } finally {
                    this.mv.loading = false;
                }
            },
        };
    }
</script>
@endpush
