@extends('layouts.app')
@section('title', 'Menu & Builder Resep HPP')
@section('page_key', 'owner-menus')

@section('content')
@php
    $ingredientsJson = $ingredients->map(function ($i) {
        return [
            'id' => $i->id,
            'name' => $i->name,
            'base_unit_id' => $i->base_unit_id,
            'base_symbol' => $i->baseUnit->symbol,
            'base_category' => $i->baseUnit->category,
            'base_multiplier' => (float) $i->baseUnit->base_multiplier,
            'avg_cost' => (float) $i->avg_cost_per_base_unit,
            'custom_conversions' => $i->unitConversions->pluck('conversion_factor', 'from_unit_id')->map(fn ($v) => (float) $v)->all(),
        ];
    })->keyBy('id');

    $unitsJson = $units->map(fn ($u) => [
        'id' => $u->id,
        'symbol' => $u->symbol,
        'name' => $u->name,
        'category' => $u->category,
        'base_multiplier' => (float) $u->base_multiplier,
    ])->keyBy('id');
@endphp

<div class="space-y-5 sm:space-y-6" x-data="menuBuilder({
    ingredients: @js($ingredientsJson),
    units: @js($unitsJson),
    defaultIngId: {{ $ingredients->first()?->id ?? 'null' }},
    defaultUnitId: {{ $units->first()?->id ?? 'null' }}
})">
    <div data-section class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-xl sm:text-2xl lg:text-3xl font-bold tracking-tight text-slate-900">Manajemen Menu & Resep BOM (HPP Otomatis)</h1>
            <p class="text-xs sm:text-sm text-slate-500">Atur resep bahan baku, izinkan bahan di-Less-On (-), dan pantau margin keuntungan secara presisi.</p>
        </div>
        <div class="grid grid-cols-2 gap-2 sm:flex sm:items-center">
            <button type="button" @click="categoryModal = true"
                    class="min-h-[44px] rounded-xl border border-slate-200 bg-white px-3.5 text-xs font-bold text-slate-700 transition hover:bg-slate-50 active:scale-95">
                + Kategori
            </button>
            <button type="button" @click="openCreate()"
                    class="min-h-[44px] rounded-xl bg-emerald-600 px-4 text-xs font-bold text-white shadow-xs transition hover:bg-emerald-700 active:scale-95 sm:text-sm">
                + Buat Menu & Resep
            </button>
        </div>
    </div>

    {{-- Filter Kategori (dropdown di < md, tab pills di >= md) --}}
    <div data-section class="space-y-2">
        {{-- Mobile (< md): Dropdown bersih dengan jumlah item --}}
        <div class="md:hidden">
            <label class="block">
                <span class="mb-1 block text-[10px] font-bold uppercase tracking-wider text-slate-400">Filter Kategori</span>
                <select x-model="catFilter" aria-label="Filter kategori menu"
                        class="min-h-[44px] w-full rounded-xl border border-slate-200 bg-white px-3 text-sm font-bold text-slate-800 shadow-2xs focus:border-emerald-500 focus:outline-none">
                    <option value="">Semua Kategori ({{ $menus->count() }})</option>
                    @foreach($categories as $cat)
                        <option value="{{ $cat->id }}">{{ $cat->name }} ({{ $menus->where('category_id', $cat->id)->count() }})</option>
                    @endforeach
                    @if($menus->whereNull('category_id')->count() > 0)
                        <option value="0">Tanpa Kategori ({{ $menus->whereNull('category_id')->count() }})</option>
                    @endif
                </select>
            </label>
        </div>

        {{-- Tablet & Desktop (>= md): Tab pills --}}
        <div class="hidden md:flex flex-wrap items-center gap-1.5" role="tablist" aria-label="Filter kategori menu">
            <button type="button" role="tab" @click="catFilter = ''" :aria-selected="catFilter === ''" data-compact
                    class="min-h-[40px] shrink-0 whitespace-nowrap rounded-xl px-3.5 text-xs font-bold transition"
                    :class="catFilter === '' ? 'bg-slate-900 text-white' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50'">
                Semua Kategori <span class="ml-1 tabular-nums opacity-70" x-text="'(' + menuTotal + ')'"></span>
            </button>
            @foreach($categories as $cat)
                <button type="button" role="tab" @click="catFilter = '{{ $cat->id }}'" :aria-selected="catFilter === '{{ $cat->id }}'" data-compact
                        class="min-h-[40px] shrink-0 whitespace-nowrap rounded-xl px-3.5 text-xs font-bold transition"
                        :class="catFilter === '{{ $cat->id }}' ? 'bg-slate-900 text-white' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50'">
                    {{ $cat->name }} <span class="ml-1 tabular-nums opacity-70">({{ $menus->where('category_id', $cat->id)->count() }})</span>
                </button>
            @endforeach
            @if($menus->whereNull('category_id')->count() > 0)
                <button type="button" role="tab" @click="catFilter = '0'" :aria-selected="catFilter === '0'" data-compact
                        class="min-h-[40px] shrink-0 whitespace-nowrap rounded-xl px-3.5 text-xs font-bold transition"
                        :class="catFilter === '0' ? 'bg-slate-900 text-white' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50'">
                    Tanpa Kategori <span class="ml-1 tabular-nums opacity-70">({{ $menus->whereNull('category_id')->count() }})</span>
                </button>
            @endif
        </div>
        <div x-show="visibleCount() === 0" x-cloak class="rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500">
            Belum ada menu pada kategori ini.
        </div>
    </div>

    {{-- Menu Grid --}}
    <div data-section class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
        @foreach($menus as $menu)
            @php
                $margin = (float) $menu->selling_price - (float) $menu->calculated_hpp;
                $marginPct = (float) $menu->selling_price > 0 ? round(($margin / (float) $menu->selling_price) * 100, 1) : 0;
                $editPayload = [
                    'id' => $menu->id,
                    'sku' => $menu->sku,
                    'name' => $menu->name,
                    'category_id' => $menu->category_id,
                    'description' => $menu->description,
                    'fulfillment_type' => $menu->fulfillment_type,
                    'selling_price' => (float) $menu->selling_price,
                    'is_active' => (bool) $menu->is_active,
                    'recipes' => $menu->recipes->map(fn ($r) => [
                        'ingredient_id' => $r->ingredient_id,
                        'input_unit_id' => $r->input_unit_id,
                        'input_quantity' => (float) $r->input_quantity,
                        'is_removable' => (bool) $r->is_removable,
                    ])->values()->all(),
                ];
            @endphp
            <div x-show="catFilter === '' || catFilter === '{{ (string) ($menu->category_id ?? 0) }}'" x-transition.opacity.duration.150ms class="rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs flex flex-col justify-between sm:p-5">
                <div>
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="flex items-center gap-1.5">
                                <span class="text-[11px] font-bold text-slate-400">{{ $menu->sku }}</span>
                                <span class="rounded-full px-2 py-0.5 text-[10px] font-bold {{ $menu->fulfillment_type === 'ready_batch' ? 'bg-amber-100 text-amber-800' : ($menu->fulfillment_type === 'direct_retail' ? 'bg-sky-100 text-sky-800' : 'bg-emerald-100 text-emerald-800') }}">
                                    {{ $menu->fulfillment_type === 'ready_batch' ? 'Ready Batch' : ($menu->fulfillment_type === 'direct_retail' ? 'Direct Retail' : 'Made to Order') }}
                                </span>
                            </div>
                            <h3 class="text-base sm:text-lg mt-1 font-bold text-slate-900">{{ $menu->name }}</h3>
                            <div class="text-xs text-slate-500">{{ $menu->category?->name ?? 'Tanpa Kategori' }}</div>
                        </div>
                        <div class="text-right tabular-nums whitespace-nowrap">
                            <div class="text-base font-bold text-slate-900">Rp{{ number_format($menu->selling_price, 0, ',', '.') }}</div>
                            <div class="text-[11px] text-slate-500">HPP: Rp{{ number_format($menu->calculated_hpp, 0, ',', '.') }}</div>
                        </div>
                    </div>

                    <div class="mt-3 flex items-center justify-between rounded-xl bg-slate-50 px-3 py-2 text-xs tabular-nums whitespace-nowrap">
                        <span class="text-slate-600">Margin Kotor</span>
                        <span class="font-bold {{ $margin >= 0 ? 'text-emerald-700' : 'text-rose-600' }}">
                            Rp{{ number_format($margin, 0, ',', '.') }} ({{ $marginPct }}%)
                        </span>
                    </div>

                    <div class="mt-3 space-y-1">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Komposisi Resep (BOM)</div>
                        @foreach($menu->recipes as $r)
                            <div class="flex items-center justify-between text-xs text-slate-700">
                                <span>
                                    {{ $r->ingredient->name }}
                                    @if($r->is_removable)
                                        <span class="rounded bg-amber-50 px-1 py-0.2 text-[10px] font-semibold text-amber-700">Less-On (-)</span>
                                    @endif
                                </span>
                                <span class="tabular-nums whitespace-nowrap font-medium">
                                    {{ rtrim(rtrim(number_format($r->input_quantity, 2, ',', '.'), '0'), ',') }} {{ $r->inputUnit->symbol }}
                                </span>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between">
                    <button type="button" @click='openEdit(@json($editPayload))'
                            class="rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-200 transition">
                        Edit Menu & Resep
                    </button>
                    <form method="POST" action="{{ route('owner.menus.destroy', $menu) }}" data-confirm="Menu “{{ $menu->name }}” akan diarsipkan dan tidak tampil lagi di POS. Lanjutkan?" data-confirm-title="Arsipkan menu" data-confirm-label="Ya, Arsipkan">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-rose-600 hover:bg-rose-50 transition">
                            Arsipkan
                        </button>
                    </form>
                </div>
            </div>
        @endforeach
    </div>

    {{-- Modal: Tambah Kategori --}}
    <x-modal show="categoryModal" panel="w-full max-w-sm rounded-2xl bg-white p-4 shadow-2xl sm:p-6">
            <h3 class="text-base sm:text-lg font-bold text-slate-900 mb-3">Tambah Kategori Menu</h3>
            <form method="POST" action="{{ route('owner.menus.categories.store') }}" class="space-y-3">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Nama Kategori</label>
                    <input type="text" name="name" required placeholder="Camilan & Snack" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Urutan Tampil</label>
                    <input type="number" name="sort_order" value="5" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm tabular-nums">
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" @click="categoryModal = false" class="rounded-xl border border-slate-200 px-3.5 py-2 text-xs font-semibold">Batal</button>
                    <button type="submit" class="rounded-xl bg-emerald-600 px-3.5 py-2 text-xs font-bold text-white">Simpan</button>
                </div>
            </form>
        </x-modal>

    {{-- Modal: Create / Edit Menu + Live HPP Recipe Builder --}}
    <x-modal show="menuModal" panel="w-full max-w-2xl rounded-2xl bg-white p-4 shadow-2xl sm:p-6">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-base sm:text-lg font-bold text-slate-900" x-text="editingId ? 'Edit Menu & Resep BOM' : 'Buat Menu Baru & Resep BOM'"></h3>
                <button @click="menuModal = false" class="text-slate-400 hover:text-slate-700 font-bold text-lg">&times;</button>
            </div>

            <form method="POST" :action="editingId ? `/owner/menus/${editingId}` : '{{ route('owner.menus.store') }}'" class="space-y-4 text-sm">
                @csrf
                <template x-if="editingId">
                    <input type="hidden" name="_method" value="PUT">
                </template>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">SKU Menu</label>
                        <input type="text" name="sku" x-model="form.sku" :readonly="!!editingId" required placeholder="MNU-BARU"
                               class="w-full rounded-xl border border-slate-200 px-3 py-2 read-only:bg-slate-100">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Nama Menu</label>
                        <input type="text" name="name" x-model="form.name" required placeholder="Mie Ayam Bakso Spesial"
                               class="w-full rounded-xl border border-slate-200 px-3 py-2">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Kategori</label>
                        <select name="category_id" x-model="form.category_id" class="w-full rounded-xl border border-slate-200 px-3 py-2">
                            <option value="">-- Umum --</option>
                            @foreach($categories as $cat)
                                <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Tipe Pemenuhan</label>
                        <select name="fulfillment_type" x-model="form.fulfillment_type" class="w-full rounded-xl border border-slate-200 px-3 py-2">
                            <option value="made_to_order">Made to Order (Masak Saat Order)</option>
                            <option value="ready_batch">Ready Batch (Masak Batch)</option>
                            <option value="direct_retail">Direct Retail (Jual Langsung)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Harga Jual (Rp)</label>
                        <input type="number" step="100" name="selling_price" x-model.number="form.selling_price" required
                               class="w-full rounded-xl border border-slate-200 px-3 py-2 tabular-nums font-bold">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Deskripsi (Untuk AI Semantic Search)</label>
                    <input type="text" name="description" x-model="form.description" placeholder="Cita rasa gurih manis, cocok dengan ekstra telur..."
                           class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
                </div>

                {{-- BOM Recipe Rows + Live HPP --}}
                <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4 space-y-3">
                    <div class="flex items-center justify-between">
                        <div>
                            <div class="text-xs font-bold uppercase tracking-wider text-slate-700">Komposisi Bahan (BOM)</div>
                            <div class="text-[11px] text-slate-500">Centang "Boleh Less-On" agar kasir bisa mengurangi bahan ini di POS.</div>
                        </div>
                        <button type="button" @click="addRecipeRow()"
                                class="min-h-[44px] rounded-lg bg-slate-900 px-3.5 text-xs font-bold text-white hover:bg-slate-800 active:scale-95 sm:min-h-[40px]">
                            + Bahan
                        </button>
                    </div>

                    <div class="space-y-2">
                        <template x-for="(row, idx) in form.recipes" :key="idx">
                            <div class="grid grid-cols-2 items-center gap-2 rounded-xl border border-slate-200 bg-white p-2.5 sm:grid-cols-12 sm:p-2">
                                <div class="col-span-2 sm:col-span-4" x-data="ingCombo(row, ingredientList)" @keydown.escape="if (open) { $event.stopPropagation(); close(); }" @click.outside="close()">
                                    <input type="hidden" :name="`recipes[${idx}][ingredient_id]`" :value="row.ingredient_id">
                                    <div class="relative">
                                        <input type="text" role="combobox" autocomplete="off" :aria-expanded="open" aria-autocomplete="list"
                                               x-ref="box" :value="open ? query : selectedName" placeholder="Cari bahan…"
                                               @focus="openList()" @click="openList()" @input="query = $event.target.value; active = 0; open = true"
                                               @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)" @keydown.enter.prevent="pickActive()" @keydown.tab="close()"
                                               class="min-h-[44px] w-full rounded-lg border border-slate-200 py-2 pl-2.5 pr-8 text-base sm:min-h-[40px] sm:text-xs">
                                        <svg class="pointer-events-none absolute right-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400 transition" :class="open ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19.5 8.25l-7.5 7.5-7.5-7.5"/></svg>
                                        <ul x-show="open" x-cloak x-transition:enter="transition ease-out duration-100" x-transition:enter-start="opacity-0 -translate-y-1" x-transition:enter-end="opacity-100 translate-y-0" x-transition:leave="transition ease-in duration-75" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
                                            role="listbox" class="absolute left-0 right-0 z-30 mt-1 max-h-56 overflow-y-auto overscroll-contain rounded-xl border border-slate-200 bg-white p-1 shadow-xl">
                                            <template x-for="(opt, i) in options" :key="opt.id">
                                                <li role="option" :aria-selected="Number(row.ingredient_id) === Number(opt.id)" @mousedown.prevent="pick(opt)" @mouseenter="active = i"
                                                    class="flex cursor-pointer items-center justify-between gap-2 rounded-lg px-2.5 py-2 text-sm sm:text-xs"
                                                    :class="[active === i ? 'bg-emerald-50 text-emerald-800' : 'text-slate-700', Number(row.ingredient_id) === Number(opt.id) ? 'font-bold' : '']">
                                                    <span class="truncate" x-text="opt.name"></span>
                                                    <span class="shrink-0 text-[10px] text-slate-400" x-text="opt.base_symbol"></span>
                                                </li>
                                            </template>
                                            <li x-show="options.length === 0" class="px-2.5 py-3 text-center text-xs text-slate-400">Bahan tidak ditemukan.</li>
                                        </ul>
                                    </div>
                                </div>
                                <div class="col-span-1 sm:col-span-2">
                                    <input type="number" step="0.01" min="0.01" :name="`recipes[${idx}][input_quantity]`" x-model.number="row.input_quantity"
                                           inputmode="decimal" class="min-h-[44px] w-full rounded-lg border border-slate-200 px-2 text-base tabular-nums sm:min-h-[40px] sm:text-xs">
                                </div>
                                <div class="col-span-1 sm:col-span-2">
                                    <select :name="`recipes[${idx}][input_unit_id]`" x-model.number="row.input_unit_id"
                                            class="min-h-[44px] w-full rounded-lg border border-slate-200 px-2 text-base sm:min-h-[40px] sm:text-xs">
                                        @foreach($units as $u)
                                            <option value="{{ $u->id }}">{{ $u->symbol }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-span-1 flex min-h-[44px] items-center gap-2 sm:col-span-3 sm:min-h-0">
                                    <input type="checkbox" :name="`recipes[${idx}][is_removable]`" value="1" x-model="row.is_removable"
                                           class="h-5 w-5 rounded border-slate-300 text-amber-600">
                                    <span class="text-[11px] text-slate-600">Less-On (-)</span>
                                </div>
                                <div class="col-span-1 text-right">
                                    <button type="button" @click="removeRecipeRow(idx)" x-show="form.recipes.length > 1"
                                            class="h-11 w-11 rounded-lg text-xl font-bold leading-none text-rose-500 hover:bg-rose-50 hover:text-rose-700 sm:h-9 sm:w-9" aria-label="Hapus bahan">&times;</button>
                                </div>
                            </div>
                        </template>
                    </div>

                    {{-- Live HPP Summary --}}
                    <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-emerald-50 border border-emerald-200 px-3.5 py-2.5 text-xs tabular-nums whitespace-nowrap">
                        <div>
                            Estimasi HPP Resep: <strong class="text-slate-900" x-text="formatRp(liveHpp())"></strong>
                        </div>
                        <div>
                            Estimasi Margin:
                            <strong :class="(form.selling_price - liveHpp()) >= 0 ? 'text-emerald-700' : 'text-rose-600'"
                                    x-text="formatRp(form.selling_price - liveHpp())"></strong>
                        </div>
                    </div>
                </div>

                <template x-if="editingId">
                    <label class="flex items-center gap-2 text-xs font-medium text-slate-700">
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" name="is_active" value="1" x-model="form.is_active" class="rounded border-slate-300 text-emerald-600">
                        Menu Aktif di POS Kasir
                    </label>
                </template>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="menuModal = false" class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-600">Batal</button>
                    <button type="submit" class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-bold text-white hover:bg-emerald-700">Simpan Menu & Resep</button>
                </div>
            </form>
        </x-modal>
</div>
@endsection

@push('scripts')
<script>
    /* Combobox bahan: dibuka = tampilkan SEMUA bahan; mengetik = saring langsung. */
    function ingCombo(row, list) {
        return {
            row, list, open: false, query: '', active: 0,
            get selectedName() { return this.list.find((i) => Number(i.id) === Number(this.row.ingredient_id))?.name || ''; },
            get options() {
                const q = this.query.trim().toLowerCase();
                return q ? this.list.filter((i) => i.name.toLowerCase().includes(q)) : this.list;
            },
            openList() {
                if (!this.open) { this.query = ''; this.open = true; this.active = Math.max(0, this.list.findIndex((i) => Number(i.id) === Number(this.row.ingredient_id))); this.$nextTick(() => this.$el.querySelector('[aria-selected=true]')?.scrollIntoView({ block: 'nearest' })); }
            },
            close() { this.open = false; this.query = ''; },
            move(d) {
                if (!this.open) { this.openList(); return; }
                const n = this.options.length; if (!n) return;
                this.active = (this.active + d + n) % n;
                this.$nextTick(() => this.$el.querySelectorAll('[role=option]')[this.active]?.scrollIntoView({ block: 'nearest' }));
            },
            pick(opt) { this.row.ingredient_id = Number(opt.id); this.close(); this.$refs.box?.blur(); },
            pickActive() { const o = this.options[this.active]; if (o) this.pick(o); },
        };
    }

    function menuBuilder(cfg) {
        return {
            ingredients: cfg.ingredients,
            units: cfg.units,
            catFilter: '',
            menuTotal: {{ $menus->count() }},
            get ingredientList() { return Object.values(this.ingredients).sort((a, b) => a.name.localeCompare(b.name, 'id')); },
            visibleCount() {
                const counts = @js($menus->groupBy(fn ($m) => (string) ($m->category_id ?? 0))->map->count());
                return this.catFilter === '' ? this.menuTotal : (counts[this.catFilter] || 0);
            },
            categoryModal: false,
            menuModal: false,
            editingId: null,
            form: {
                sku: '',
                name: '',
                category_id: '',
                description: '',
                fulfillment_type: 'made_to_order',
                selling_price: 15000,
                is_active: true,
                recipes: []
            },

            openCreate() {
                this.editingId = null;
                this.form = {
                    sku: '',
                    name: '',
                    category_id: '',
                    description: '',
                    fulfillment_type: 'made_to_order',
                    selling_price: 18000,
                    is_active: true,
                    recipes: [{
                        ingredient_id: cfg.defaultIngId,
                        input_unit_id: cfg.defaultUnitId,
                        input_quantity: 100,
                        is_removable: true
                    }]
                };
                this.menuModal = true;
            },

            openEdit(payload) {
                this.editingId = payload.id;
                this.form = {
                    sku: payload.sku,
                    name: payload.name,
                    category_id: payload.category_id || '',
                    description: payload.description || '',
                    fulfillment_type: payload.fulfillment_type,
                    selling_price: Number(payload.selling_price),
                    is_active: Boolean(payload.is_active),
                    recipes: payload.recipes.length ? payload.recipes : [{
                        ingredient_id: cfg.defaultIngId,
                        input_unit_id: cfg.defaultUnitId,
                        input_quantity: 100,
                        is_removable: true
                    }]
                };
                this.menuModal = true;
            },

            addRecipeRow() {
                this.form.recipes.push({
                    ingredient_id: cfg.defaultIngId,
                    input_unit_id: cfg.defaultUnitId,
                    input_quantity: 10,
                    is_removable: true
                });
            },

            removeRecipeRow(idx) {
                this.form.recipes.splice(idx, 1);
            },

            liveHpp() {
                let total = 0;
                for (const row of this.form.recipes) {
                    const ing = this.ingredients[row.ingredient_id];
                    const unit = this.units[row.input_unit_id];
                    if (!ing || !unit) continue;

                    const qty = Number(row.input_quantity || 0);
                    let qtyBase = qty;
                    if (Number(unit.id) === Number(ing.base_unit_id)) {
                        qtyBase = qty;
                    } else if (ing.custom_conversions && ing.custom_conversions[unit.id]) {
                        qtyBase = qty * Number(ing.custom_conversions[unit.id]);
                    } else if (unit.category === ing.base_category && ing.base_multiplier > 0) {
                        qtyBase = qty * (Number(unit.base_multiplier) / Number(ing.base_multiplier));
                    }
                    total += qtyBase * Number(ing.avg_cost || 0);
                }
                return Math.round(total);
            },

            formatRp(val) {
                return 'Rp' + Math.round(Number(val || 0)).toLocaleString('id-ID');
            }
        };
    }
</script>
@endpush
