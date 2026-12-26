@extends('layouts.app')
@section('title', 'Manajemen Booth & Akun Kasir')
@section('page_key', 'owner-booths')

@section('content')
<div class="space-y-5 sm:space-y-6" x-data="{
    boothModal: false,
    cashierModal: false,
    editCashierModal: false,
    editingCashier: { id: null, name: '', phone: '', pin_code: '', is_active: true, booth_ids: [], can_restock: true, can_record_expense: true },
    openEditCashier(c) {
        this.editingCashier = c;
        this.editCashierModal = true;
    }
}">
    <div data-section class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-xl sm:text-2xl lg:text-3xl font-bold tracking-tight text-slate-900">Manajemen Multi-Booth & Kasir</h1>
            <p class="text-xs sm:text-sm text-slate-500">Kasir dibuat eksklusif oleh Owner dengan PIN 6-digit dan penugasan akses booth spesifik.</p>
        </div>
        <div class="grid grid-cols-2 gap-2 sm:flex sm:items-center">
            <button type="button" @click="boothModal = true"
                    class="rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs sm:text-sm font-bold text-slate-700 hover:bg-slate-50 active:scale-95 transition">
                + Tambah Booth
            </button>
            <button type="button" @click="cashierModal = true"
                    class="rounded-xl bg-emerald-600 px-4 py-2 text-xs sm:text-sm font-bold text-white hover:bg-emerald-700 active:scale-95 transition shadow-xs">
                + Tambah Kasir Baru
            </button>
        </div>
    </div>

    {{-- Booths Grid --}}
    <div data-section>
        <h2 class="text-base sm:text-lg font-bold uppercase tracking-wider text-slate-500 mb-3">Daftar Booth Usaha ({{ $booths->count() }})</h2>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach($booths as $b)
                <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs flex flex-col justify-between space-y-4">
                    <div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="rounded-lg bg-slate-900 px-2.5 py-1 text-xs font-bold text-white">{{ $b->code }}</span>
                            <span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold {{ $b->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' }}">
                                {{ $b->is_active ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </div>
                        <h3 class="text-base sm:text-lg mt-2.5 font-bold text-slate-900">{{ $b->name }}</h3>
                        <p class="text-xs text-slate-500 mt-0.5">{{ $b->address ?: 'Alamat belum diisi' }}</p>
                        <div class="mt-3 flex items-center gap-3 text-xs text-slate-600">
                            <span>Mode: <strong>{{ $b->business_mode }}</strong></span>
                            <span>·</span>
                            <span>{{ $b->assignments_count }} Kasir</span>
                        </div>

                        {{-- Kasir bertugas saat ini --}}
                        @php $onDuty = $onDutyByBooth[$b->id] ?? collect(); @endphp
                        <div class="mt-3 rounded-xl border {{ $onDuty->isNotEmpty() ? 'border-emerald-100 bg-emerald-50/60' : 'border-slate-100 bg-slate-50/70' }} px-3 py-2">
                            <div class="text-[10px] font-bold uppercase tracking-wider {{ $onDuty->isNotEmpty() ? 'text-emerald-700' : 'text-slate-400' }}">Kasir Bertugas</div>
                            @if($onDuty->isNotEmpty())
                                <div class="mt-1 flex flex-wrap gap-1.5">
                                    @foreach($onDuty as $dutyCashier)
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-white px-2.5 py-0.5 text-[11px] font-semibold text-slate-800 ring-1 ring-emerald-200/80">
                                            <span class="relative flex h-2 w-2 shrink-0">
                                                @if($dutyCashier->isOnline())
                                                    <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75"></span>
                                                @endif
                                                <span class="relative inline-flex h-2 w-2 rounded-full {{ $dutyCashier->isOnline() ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
                                            </span>
                                            <span>{{ $dutyCashier->name }}</span>
                                        </span>
                                    @endforeach
                                </div>
                            @else
                                <div class="mt-0.5 text-[11px] text-slate-400">Belum ada kasir online</div>
                            @endif
                        </div>
                    </div>

                    <div class="flex items-center gap-2 pt-3 border-t border-slate-100">
                        <a href="{{ route('booth.pos', $b) }}"
                           class="flex-1 text-center rounded-xl bg-emerald-50 px-3 py-2 text-xs font-bold text-emerald-700 hover:bg-emerald-100 transition">
                            Buka POS
                        </a>
                        <a href="{{ route('booth.inventory', $b) }}"
                           class="flex-1 text-center rounded-xl bg-slate-100 px-3 py-2 text-xs font-bold text-slate-700 hover:bg-slate-200 transition">
                            Stok Booth
                        </a>
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    {{-- Cashiers Table --}}
    <div data-section class="rounded-2xl border border-slate-200 bg-white shadow-2xs overflow-hidden">
        <div class="px-4 py-3.5 sm:px-5 sm:py-4 border-b border-slate-200 flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
            <h2 class="text-base sm:text-lg font-bold text-slate-900">Daftar Akun Kasir ({{ $cashiers->count() }})</h2>
            <span class="text-[11px] sm:text-xs text-slate-500">Gunakan PIN 6-digit untuk pergantian kasir cepat di header POS</span>
        </div>
        <div class="overflow-x-auto">
            <table class="sticky-first-col w-full text-xs sm:text-sm">
                <thead class="bg-slate-50 border-b border-slate-200 text-left text-[11px] font-bold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Nama Kasir</th>
                        <th class="px-4 py-3">Email Login</th>
                        <th class="px-4 py-3">PIN POS</th>
                        <th class="px-4 py-3">Booth Penugasan</th>
                        <th class="px-4 py-3">Izin Tambahan</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($cashiers as $c)
                        @php
                            $firstAssign = $c->boothAssignments->first();
                            $editPayload = [
                                'id' => $c->id,
                                'name' => $c->name,
                                'phone' => $c->phone,
                                'pin_code' => '',
                                'is_active' => (bool) $c->is_active,
                                'booth_ids' => $c->boothAssignments->pluck('booth_id')->values()->all(),
                                'can_restock' => (bool) ($firstAssign?->can_restock ?? true),
                                'can_record_expense' => (bool) ($firstAssign?->can_record_expense ?? true),
                            ];
                        @endphp
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-3">
                                <div class="font-bold text-slate-900">{{ $c->name }}</div>
                                @if($c->isOnline())
                                    <div class="mt-1 inline-flex flex-wrap items-center gap-1.5 rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-bold text-emerald-700 ring-1 ring-emerald-200/70">
                                        <span class="relative flex h-2 w-2 shrink-0">
                                            <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75"></span>
                                            <span class="relative inline-flex h-2 w-2 rounded-full bg-emerald-500"></span>
                                        </span>
                                        <span>Online</span>
                                        @if($c->activeBooth)
                                            <span class="font-semibold text-emerald-800/80">· {{ $c->activeBooth->code }}</span>
                                        @endif
                                    </div>
                                @else
                                    <div class="mt-1 inline-flex flex-wrap items-center gap-1.5 rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-500">
                                        <span class="h-2 w-2 shrink-0 rounded-full bg-slate-400"></span>
                                        <span>Offline</span>
                                        @if($c->last_seen_at)
                                            <span class="font-normal text-slate-400">· {{ $c->last_seen_at->diffForHumans() }}</span>
                                        @endif
                                    </div>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-slate-600">{{ $c->email }}</td>
                            <td class="px-4 py-3 whitespace-nowrap" x-data="pinCell({{ $c->id }}, @js($c->hasRevealablePin()), @js($c->name), '{{ route('owner.cashiers.pin', $c) }}')" @blur.window="hide()">
                                <div class="inline-flex items-center gap-1">
                                    <span class="inline-block min-w-[5.25rem] font-mono text-sm font-bold tabular-nums tracking-widest" :class="shown ? 'text-slate-900' : 'text-slate-400'" x-text="shown ? pin : '••••••'" aria-live="off"></span>
                                    <button type="button" data-compact
                                            @mousedown.prevent="show()" @mouseup="hide()" @mouseleave="hide()"
                                            @touchstart.prevent="show()" @touchend="hide()" @touchcancel="hide()" @contextmenu.prevent
                                            @keydown.space.prevent="show()" @keyup.space="hide()" @keydown.enter.prevent="show()" @keyup.enter="hide()" @blur="hide()"
                                            :disabled="!available" :aria-pressed="shown" aria-label="Tahan untuk melihat PIN" :title="available ? 'Tahan untuk melihat PIN' : 'PIN lama belum dapat ditampilkan — atur ulang PIN lewat Atur Akses'"
                                            class="inline-flex h-9 w-9 select-none items-center justify-center rounded-lg text-slate-500 transition hover:bg-slate-100 hover:text-slate-800 disabled:cursor-not-allowed disabled:opacity-40 sm:h-8 sm:w-8"
                                            :class="shown ? 'bg-emerald-50 text-emerald-700' : ''" style="touch-action: none; -webkit-touch-callout: none;">
                                        <svg x-show="!shown" class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.04 12.32a1 1 0 010-.64C3.42 7.51 7.36 4.5 12 4.5c4.64 0 8.57 3.01 9.96 7.18.07.21.07.43 0 .64C20.58 16.49 16.64 19.5 12 19.5c-4.64 0-8.57-3.01-9.96-7.18z"/><circle cx="12" cy="12" r="3"/></svg>
                                        <svg x-show="shown" x-cloak class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3.98 8.22A10.48 10.48 0 001.93 12c1.29 4.34 5.31 7.5 10.07 7.5 1.99 0 3.84-.55 5.43-1.5M6.23 6.23A10.45 10.45 0 0112 4.5c4.76 0 8.77 3.16 10.07 7.5a10.52 10.52 0 01-4.29 5.77M6.23 6.23L3 3m3.23 3.23l3.65 3.65m7.89 7.89L21 21m-3.23-3.23l-3.65-3.65m0 0a3 3 0 10-4.24-4.24m4.24 4.24L9.88 9.88"/></svg>
                                    </button>
                                    <button type="button" data-compact @click="copy()" :disabled="!available || busy" aria-label="Salin PIN" :title="available ? 'Salin PIN ke clipboard' : 'PIN lama belum dapat disalin — atur ulang PIN lewat Atur Akses'"
                                            class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-slate-500 transition hover:bg-slate-100 hover:text-slate-800 disabled:cursor-not-allowed disabled:opacity-40 sm:h-8 sm:w-8">
                                        <svg class="h-[17px] w-[17px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V6a2 2 0 012-2h9"/></svg>
                                    </button>
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap gap-1">
                                    @foreach($c->assignedBooths as $ab)
                                        <span class="rounded bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-700">{{ $ab->code }}</span>
                                    @endforeach
                                </div>
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-600">
                                @if($firstAssign?->can_restock)
                                    <span class="rounded bg-emerald-50 px-1.5 py-0.5 text-[10px] font-semibold text-emerald-700">Restock</span>
                                @endif
                                @if($firstAssign?->can_record_expense)
                                    <span class="rounded bg-amber-50 px-1.5 py-0.5 text-[10px] font-semibold text-amber-700">Catat Biaya</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <span class="rounded-full px-2 py-0.5 text-[11px] font-bold {{ $c->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' }}">
                                    {{ $c->is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <button type="button" @click='openEditCashier(@json($editPayload))'
                                        class="rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-200">
                                    Atur Akses
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-8 text-center text-xs text-slate-500">Belum ada akun kasir. Klik <strong>+ Tambah Kasir Baru</strong>.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Modal: Tambah Booth --}}
    <x-modal show="boothModal" panel="w-full max-w-md rounded-2xl bg-white p-4 shadow-2xl sm:p-6">
            <h3 class="text-base sm:text-lg font-bold text-slate-900 mb-4">Tambah Booth / Cabang Baru</h3>
            <form method="POST" action="{{ route('owner.booths.store') }}" class="space-y-3 text-sm">
                @csrf
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Kode Booth</label>
                        <input type="text" name="code" required placeholder="BOOTH-03" class="w-full rounded-xl border border-slate-200 px-3 py-2">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Mode Bisnis</label>
                        <select name="business_mode" class="w-full rounded-xl border border-slate-200 px-3 py-2">
                            <option value="fnb_kitchen">Dapur F&B</option>
                            <option value="hybrid">Hybrid</option>
                            <option value="retail_kelontong">Retail / Kelontong</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Nama Booth</label>
                    <input type="text" name="name" required placeholder="WarungOps Cabang Mall" class="w-full rounded-xl border border-slate-200 px-3 py-2">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Alamat</label>
                    <textarea name="address" rows="2" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs"></textarea>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="boothModal = false" class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold">Batal</button>
                    <button type="submit" class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-bold text-white">Simpan Booth</button>
                </div>
            </form>
        </x-modal>

    {{-- Modal: Tambah Kasir --}}
    <x-modal show="cashierModal" panel="w-full max-w-lg rounded-2xl bg-white p-4 shadow-2xl sm:p-6">
            <h3 class="text-base sm:text-lg font-bold text-slate-900 mb-4">Buat Akun Kasir Baru</h3>
            <form method="POST" action="{{ route('owner.cashiers.store') }}" class="space-y-3 text-sm">
                @csrf
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Nama Kasir</label>
                        <input type="text" name="name" required class="w-full rounded-xl border border-slate-200 px-3 py-2">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">No. HP</label>
                        <input type="text" name="phone" class="w-full rounded-xl border border-slate-200 px-3 py-2">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Email Login</label>
                        <input type="email" name="email" required class="w-full rounded-xl border border-slate-200 px-3 py-2">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Kata Sandi</label>
                        <input type="password" name="password" required minlength="6" class="w-full rounded-xl border border-slate-200 px-3 py-2">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">PIN POS Cepat (6 Digit Angka)</label>
                    <input type="text" name="pin_code" required maxlength="6" pattern="\d{6}" placeholder="123456" class="w-full rounded-xl border border-slate-200 px-3 py-2 font-mono">
                </div>
                <div class="rounded-xl bg-slate-50 p-3 border border-slate-200 space-y-2">
                    <div class="text-xs font-bold text-slate-700">Penugasan Booth:</div>
                    @foreach($booths as $b)
                        <label class="flex items-center gap-2 text-xs text-slate-700">
                            <input type="checkbox" name="booth_ids[]" value="{{ $b->id }}" class="rounded border-slate-300 text-emerald-600">
                            <span>{{ $b->code }} — {{ $b->name }}</span>
                        </label>
                    @endforeach
                </div>
                <div class="flex items-center gap-4 text-xs">
                    <label class="flex items-center gap-1.5">
                        <input type="checkbox" name="can_restock" value="1" checked class="rounded border-slate-300 text-emerald-600">
                        Boleh Restock & Prep
                    </label>
                    <label class="flex items-center gap-1.5">
                        <input type="checkbox" name="can_record_expense" value="1" checked class="rounded border-slate-300 text-emerald-600">
                        Boleh Catat Pengeluaran
                    </label>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="cashierModal = false" class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold">Batal</button>
                    <button type="submit" class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-bold text-white">Simpan Kasir</button>
                </div>
            </form>
        </x-modal>

    {{-- Modal: Edit Kasir --}}
    <x-modal show="editCashierModal" panel="w-full max-w-lg rounded-2xl bg-white p-4 shadow-2xl sm:p-6">
            <h3 class="text-base sm:text-lg font-bold text-slate-900 mb-4">Atur Akses Kasir</h3>
            <form method="POST" :action="`/owner/cashiers/${editingCashier.id}`" class="space-y-3 text-sm">
                @csrf
                @method('PUT')
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Nama Kasir</label>
                        <input type="text" name="name" x-model="editingCashier.name" required class="w-full rounded-xl border border-slate-200 px-3 py-2">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">PIN POS (6 Digit)</label>
                        <input type="text" name="pin_code" x-model="editingCashier.pin_code" maxlength="6" pattern="\d{6}" inputmode="numeric" placeholder="Kosongkan jika tidak diganti" class="w-full rounded-xl border border-slate-200 px-3 py-2 font-mono">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">No. HP</label>
                        <input type="text" name="phone" x-model="editingCashier.phone" class="w-full rounded-xl border border-slate-200 px-3 py-2">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Kata Sandi Baru (Opsional)</label>
                        <input type="password" name="password" class="w-full rounded-xl border border-slate-200 px-3 py-2">
                    </div>
                </div>
                <div class="rounded-xl bg-slate-50 p-3 border border-slate-200 space-y-2">
                    <div class="text-xs font-bold text-slate-700">Penugasan Booth:</div>
                    @foreach($booths as $b)
                        <label class="flex items-center gap-2 text-xs text-slate-700">
                            <input type="checkbox" name="booth_ids[]" value="{{ $b->id }}"
                                   :checked="editingCashier.booth_ids.includes({{ $b->id }})"
                                   class="rounded border-slate-300 text-emerald-600">
                            <span>{{ $b->code }} — {{ $b->name }}</span>
                        </label>
                    @endforeach
                </div>
                <div class="flex flex-wrap items-center gap-4 text-xs">
                    <label class="flex items-center gap-1.5">
                        <input type="checkbox" name="can_restock" value="1" x-model="editingCashier.can_restock" class="rounded border-slate-300 text-emerald-600">
                        Boleh Restock
                    </label>
                    <label class="flex items-center gap-1.5">
                        <input type="checkbox" name="can_record_expense" value="1" x-model="editingCashier.can_record_expense" class="rounded border-slate-300 text-emerald-600">
                        Boleh Catat Biaya
                    </label>
                    <label class="flex items-center gap-1.5">
                        <input type="checkbox" name="is_active" value="1" x-model="editingCashier.is_active" class="rounded border-slate-300 text-emerald-600">
                        Akun Aktif
                    </label>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="editCashierModal = false" class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold">Batal</button>
                    <button type="submit" class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-bold text-white">Simpan Perubahan</button>
                </div>
            </form>
        </x-modal>
</div>
@endsection

@push('scripts')
<script>
    /* PIN POS: tahan untuk melihat (mousedown/touchstart → mouseup/touchend/mouseleave) & salin 1 klik.
       PIN diambil on-demand dari endpoint khusus Owner (tidak pernah ada di HTML) dan dihapus dari memori saat dilepas. */
    function pinCell(id, available, name, url) {
        return {
            id, available, name, url, pin: '', shown: false, pressed: false, busy: false,
            async fetchPin() {
                const res = await fetch(this.url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', cache: 'no-store' });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || !data.pin) {
                    this.available = false;
                    throw new Error(data.message || 'PIN tidak dapat ditampilkan.');
                }
                return data.pin;
            },
            async show() {
                if (!this.available || this.pressed) return;
                this.pressed = true;
                try {
                    const pin = await this.fetchPin();
                    if (this.pressed) { this.pin = pin; this.shown = true; }
                } catch (e) {
                    this.pressed = false;
                    window.WarungOps?.toast(e.message, 'warning');
                }
            },
            hide() { this.pressed = false; this.shown = false; this.pin = ''; },
            async copy() {
                if (!this.available || this.busy) return;
                this.busy = true;
                try {
                    const pin = await this.fetchPin();
                    await window.WarungOps.copy(pin, `PIN kasir ${this.name} disalin. Siap ditempel ke chat.`);
                } catch (e) {
                    window.WarungOps?.toast(e.message, 'error');
                } finally { this.busy = false; }
            },
        };
    }
</script>
@endpush
