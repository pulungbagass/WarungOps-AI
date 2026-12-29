@extends('layouts.app')
@section('title', 'Detail Kalender — '.$targetDate->translatedFormat('d M Y'))
@section('page_key', 'owner-calendar-day')

@section('content')
<div class="space-y-6 min-w-0 w-full" x-data="calendarDayPage(@js($cashiers))">
    {{-- Header --}}
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <a href="{{ route('owner.calendar.index', ['date' => $dateStr]) }}"
               class="inline-flex items-center gap-1 text-xs font-semibold text-emerald-700 hover:underline">
                ← Kembali ke Kalender Operasional
            </a>
            <h1 class="mt-1 text-xl sm:text-2xl lg:text-3xl font-bold tracking-tight text-slate-900">
                {{ $targetDate->translatedFormat('l, d F Y') }}
            </h1>
        </div>
        <button type="button" @click="addShiftModal = true"
                class="inline-flex min-h-[42px] shrink-0 items-center justify-center rounded-xl bg-emerald-600 px-4 text-xs font-bold text-white shadow-xs transition hover:bg-emerald-700 active:scale-95">
            + Tambah Shift Manual
        </button>
    </div>

    {{-- Section 1: Jadwal Shift per Booth --}}
    <div class="rounded-2xl border border-slate-200 bg-white p-4 sm:p-5 shadow-2xs space-y-4">
        <h2 class="text-base sm:text-lg font-bold text-slate-900">1. Jadwal Shift per Booth</h2>

        @forelse($booths as $booth)
            @php $bShifts = $shiftsByBooth->get($booth->id, collect()); @endphp
            <div class="rounded-xl border border-slate-200/80 bg-slate-50/50 p-3.5 space-y-2.5">
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <span class="rounded-lg bg-slate-900 px-2 py-0.5 text-[11px] font-bold text-white">{{ $booth->code }}</span>
                        <span class="text-sm font-bold text-slate-800">{{ $booth->name }}</span>
                    </div>
                    <span class="text-[11px] font-semibold text-slate-500">{{ $bShifts->count() }} shift</span>
                </div>

                @if($bShifts->isNotEmpty())
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-2.5">
                        @foreach($bShifts as $s)
                            @php
                                $badgeCls = match($s->status) {
                                    'scheduled' => 'bg-emerald-100 text-emerald-800',
                                    'swapped' => 'bg-amber-100 text-amber-800',
                                    'leave' => 'bg-rose-100 text-rose-700',
                                    default => 'bg-slate-200 text-slate-600',
                                };
                            @endphp
                            <div class="flex flex-col justify-between gap-2.5 rounded-xl border border-slate-200 bg-white p-3">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span class="text-xs font-bold text-slate-900">Shift {{ $s->shift_number }}</span>
                                            <span class="rounded-full px-2 py-0.5 text-[10px] font-bold {{ $badgeCls }}">{{ $s->statusLabel() }}</span>
                                        </div>
                                        <div class="mt-1 text-sm font-bold text-slate-800">{{ $s->cashier?->name ?? 'Kasir' }}</div>
                                        @if($s->originalCashier)
                                            <div class="text-[11px] text-amber-700">Menggantikan: {{ $s->originalCashier->name }}</div>
                                        @endif
                                        <div class="mt-0.5 text-xs font-semibold tabular-nums text-slate-500">{{ $s->timeRangeLabel() }} WIB</div>
                                        @if($s->notes)
                                            <div class="mt-1 text-[11px] text-slate-400">{{ $s->notes }}</div>
                                        @endif
                                    </div>
                                </div>
                                <div class="flex flex-wrap items-center gap-1.5 border-t border-slate-100 pt-2">
                                    <button type="button"
                                            @click="openLeaveModal({{ $s->id }}, {{ $s->booth_id }}, {{ $s->user_id }}, @js($s->cashier?->name ?? ''), @js($booth->code.' · Shift '.$s->shift_number.' ('.$s->timeRangeLabel().')'))"
                                            class="rounded-lg border border-amber-200 bg-amber-50 px-2.5 py-1 text-[11px] font-bold text-amber-800 hover:bg-amber-100">
                                        Atur Izin / Tukar Shift
                                    </button>
                                    <form method="POST" action="{{ route('owner.shifts.destroy', $s) }}"
                                          data-confirm="Hapus jadwal shift ini?" data-confirm-title="Hapus Shift" data-confirm-label="Ya, Hapus">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="rounded-lg px-2 py-1 text-[11px] font-semibold text-rose-600 hover:bg-rose-50">Hapus</button>
                                    </form>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="text-xs text-slate-400">Belum ada shift terjadwal di booth ini.</div>
                @endif
            </div>
        @empty
            <div class="text-xs text-slate-500">Belum ada booth terdaftar.</div>
        @endforelse
    </div>

    {{-- Section 2: Riwayat Izin & Tukar Shift Hari Itu --}}
    <div class="rounded-2xl border border-slate-200 bg-white p-4 sm:p-5 shadow-2xs space-y-3">
        <h2 class="text-base sm:text-lg font-bold text-slate-900">2. Riwayat Izin &amp; Tukar Shift Hari Ini</h2>
        @forelse($leaveRecords as $rec)
            <div class="rounded-xl border border-amber-200/70 bg-amber-50/40 p-3.5 text-xs space-y-1">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="rounded-full bg-amber-100 px-2.5 py-0.5 text-[10px] font-bold text-amber-800">{{ $rec->typeLabel() }}</span>
                    <span class="font-bold text-slate-800">{{ $rec->shift?->booth?->code }} · {{ $rec->cashier?->name }}</span>
                    @if($rec->swapWith)
                        <span class="text-emerald-700 font-semibold">→ Digantikan oleh {{ $rec->swapWith->name }}</span>
                    @endif
                </div>
                <div class="text-slate-700">Alasan: {{ $rec->reason }}</div>
                @if($rec->booth_stability_note)
                    <div class="text-[11px] font-semibold text-slate-500">{{ $rec->booth_stability_note }}</div>
                @endif
            </div>
        @empty
            <div class="rounded-xl border border-dashed border-slate-200 p-4 text-center text-xs text-slate-500">
                Tidak ada catatan izin atau tukar shift pada tanggal ini.
            </div>
        @endforelse
    </div>

    {{-- Section 3: Catatan & Pengingat Operasional Hari Itu --}}
    <div class="rounded-2xl border border-slate-200 bg-white p-4 sm:p-5 shadow-2xs space-y-3">
        <h2 class="text-base sm:text-lg font-bold text-slate-900">3. Catatan &amp; Pengingat Operasional</h2>
        @forelse($notes as $note)
            <div class="flex flex-wrap items-start justify-between gap-3 rounded-xl border {{ $note->is_resolved ? 'border-slate-200 bg-slate-50 opacity-75' : 'border-sky-200/80 bg-sky-50/40' }} p-3.5">
                <div class="min-w-0 flex-1 space-y-1">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-600">{{ $note->booth?->code ?? 'SEMUA BOOTH' }}</span>
                        @if($note->remind_at)
                            <span class="rounded-full bg-sky-100 px-2 py-0.5 text-[10px] font-bold text-sky-800">⏰ {{ $note->remind_at->format('H:i') }} WIB</span>
                        @endif
                        @if($note->is_resolved)
                            <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-700">Selesai</span>
                        @endif
                    </div>
                    <h3 class="text-sm font-bold text-slate-900 {{ $note->is_resolved ? 'line-through' : '' }}">{{ $note->title }}</h3>
                    <p class="text-xs leading-relaxed text-slate-600 whitespace-pre-line">{{ $note->content }}</p>
                </div>
                <form method="POST" action="{{ route('owner.notes.toggle', $note) }}" class="shrink-0">
                    @csrf
                    <button type="submit" class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-emerald-50 hover:text-emerald-700">
                        {{ $note->is_resolved ? 'Buka Lagi' : 'Tandai Selesai' }}
                    </button>
                </form>
            </div>
        @empty
            <div class="rounded-xl border border-dashed border-slate-200 p-4 text-center text-xs text-slate-500">
                Tidak ada catatan atau pengingat operasional pada tanggal ini.
            </div>
        @endforelse
    </div>

    {{-- Modal: Tambah Shift Manual --}}
    <x-modal show="addShiftModal" panel="w-full max-w-md rounded-2xl bg-white p-5 shadow-2xl">
        <h3 class="text-base font-bold text-slate-900 mb-3">Tambah Shift Manual ({{ $targetDate->translatedFormat('d M Y') }})</h3>
        <form method="POST" action="{{ route('owner.shifts.store') }}" class="space-y-3 text-xs">
            @csrf
            <input type="hidden" name="shift_date" value="{{ $dateStr }}">
            <div>
                <label class="block font-semibold text-slate-600 mb-1">Booth</label>
                <select name="booth_id" x-model="newShiftBoothId" required class="min-h-[40px] w-full rounded-xl border border-slate-200 px-3">
                    @foreach($booths as $b)
                        <option value="{{ $b->id }}">{{ $b->code }} — {{ $b->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block font-semibold text-slate-600 mb-1">Kasir (Terdaftar di Booth Ini)</label>
                <select name="user_id" required class="min-h-[40px] w-full rounded-xl border border-slate-200 px-3">
                    <template x-for="c in eligibleCashiers(Number(newShiftBoothId))" :key="c.id">
                        <option :value="c.id" x-text="c.name"></option>
                    </template>
                </select>
            </div>
            <div class="grid grid-cols-3 gap-2.5">
                <div>
                    <label class="block font-semibold text-slate-600 mb-1">Shift Ke-</label>
                    <input type="number" name="shift_number" value="1" min="1" max="6" required class="min-h-[40px] w-full rounded-xl border border-slate-200 px-3">
                </div>
                <div>
                    <label class="block font-semibold text-slate-600 mb-1">Mulai</label>
                    <input type="time" name="start_time" value="08:00" required class="min-h-[40px] w-full rounded-xl border border-slate-200 px-3">
                </div>
                <div>
                    <label class="block font-semibold text-slate-600 mb-1">Selesai</label>
                    <input type="time" name="end_time" value="15:00" required class="min-h-[40px] w-full rounded-xl border border-slate-200 px-3">
                </div>
            </div>
            <div>
                <label class="block font-semibold text-slate-600 mb-1">Catatan (Opsional)</label>
                <input type="text" name="notes" class="min-h-[40px] w-full rounded-xl border border-slate-200 px-3">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" @click="addShiftModal = false" class="rounded-xl border border-slate-200 px-4 py-2 font-semibold">Batal</button>
                <button type="submit" class="rounded-xl bg-emerald-600 px-4 py-2 font-bold text-white">Simpan Shift</button>
            </div>
        </form>
    </x-modal>

    {{-- Modal: Atur Izin / Tukar Shift --}}
    <x-modal show="leaveModal" panel="w-full max-w-md rounded-2xl bg-white p-5 shadow-2xl">
        <h3 class="text-base font-bold text-slate-900">Atur Izin / Tukar Shift</h3>
        <p class="text-xs text-slate-500 mt-0.5 mb-3" x-text="leaveShift.label + ' — ' + leaveShift.cashierName"></p>
        <form method="POST" :action="`/owner/calendar/shifts/${leaveShift.id}/leave-swap`" class="space-y-3 text-xs">
            @csrf
            <div>
                <label class="block font-semibold text-slate-600 mb-1">Jenis</label>
                <select name="leave_type" x-model="leaveForm.leave_type" required class="min-h-[40px] w-full rounded-xl border border-slate-200 px-3">
                    <option value="planned">Cuti Terencana (≥ 7 hari)</option>
                    <option value="sudden">Izin Mendadak (&lt; 7 hari — wajib pengganti)</option>
                    <option value="off">Libur (Off)</option>
                </select>
            </div>
            <div>
                <label class="block font-semibold text-slate-600 mb-1">Kasir Pengganti (Wajib jika mendadak, harus 1 booth)</label>
                <select name="swap_with_user_id" x-model="leaveForm.swap_with_user_id" :required="leaveForm.leave_type === 'sudden'"
                        class="min-h-[40px] w-full rounded-xl border border-slate-200 px-3">
                    <option value="">— Tanpa pengganti —</option>
                    <template x-for="c in eligibleCashiers(Number(leaveShift.boothId), Number(leaveShift.userId))" :key="c.id">
                        <option :value="c.id" x-text="c.name"></option>
                    </template>
                </select>
            </div>
            <div>
                <label class="block font-semibold text-slate-600 mb-1">Alasan</label>
                <textarea name="reason" rows="3" required placeholder="Contoh: Sakit / acara keluarga / tukar jadwal..." class="w-full rounded-xl border border-slate-200 px-3 py-2"></textarea>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" @click="leaveModal = false" class="rounded-xl border border-slate-200 px-4 py-2 font-semibold">Batal</button>
                <button type="submit" class="rounded-xl bg-amber-600 px-4 py-2 font-bold text-white hover:bg-amber-700">Simpan</button>
            </div>
        </form>
    </x-modal>
</div>
@endsection

@push('scripts')
<script>
    function calendarDayPage(cashiers) {
        return {
            cashiers,
            addShiftModal: false,
            newShiftBoothId: {{ $booths->first()?->id ?? 'null' }},
            leaveModal: false,
            leaveShift: { id: null, boothId: null, userId: null, cashierName: '', label: '' },
            leaveForm: { leave_type: 'sudden', swap_with_user_id: '' },

            eligibleCashiers(boothId, excludeId = null) {
                return this.cashiers.filter((c) => c.booth_ids.includes(boothId) && c.id !== excludeId);
            },

            openLeaveModal(id, boothId, userId, cashierName, label) {
                this.leaveShift = { id, boothId, userId, cashierName, label };
                this.leaveForm = { leave_type: 'sudden', swap_with_user_id: '' };
                this.leaveModal = true;
            },
        };
    }
</script>
@endpush
