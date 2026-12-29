@extends('layouts.app')
@section('title', 'Dashboard Kasir')
@section('page_key', 'cashier-dashboard')

@section('content')
<div class="space-y-6 min-w-0 w-full">
    {{-- Greeting Header --}}
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="min-w-0">
            <div class="inline-flex items-center gap-1.5 rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-bold text-emerald-800">
                <span class="relative flex h-2 w-2">
                    <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75"></span>
                    <span class="relative inline-flex h-2 w-2 rounded-full bg-emerald-600"></span>
                </span>
                Online · Dashboard Kasir
            </div>
            <h1 class="mt-1.5 text-xl sm:text-2xl lg:text-3xl font-bold tracking-tight text-slate-900">Halo, {{ $cashier->name }}</h1>
            <div class="mt-1 flex flex-wrap items-center gap-1.5">
                @forelse($assignedBooths as $ab)
                    <span class="rounded-lg bg-slate-900 px-2 py-0.5 text-[10px] font-bold text-white">{{ $ab->code }}</span>
                @empty
                    <span class="text-xs text-slate-500">Belum ada booth yang ditugaskan.</span>
                @endforelse
            </div>
        </div>
    </div>

    {{-- Summary Cards --}}
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 sm:gap-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs">
            <div class="text-xs font-medium text-slate-500">Transaksi Lunas Hari Ini</div>
            <div class="mt-1 text-2xl font-bold text-emerald-600 tabular-nums"
                 x-data="animatedNumber({{ (int) $todayTransactionsCount }}, '', ' Transaksi')" x-text="formatted">{{ $todayTransactionsCount }} Transaksi</div>
            <div class="mt-1 text-[11px] text-slate-500">Ditangani oleh akun Anda hari ini</div>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs">
            <div class="text-xs font-medium text-slate-500">Shift Hari Ini</div>
            <div class="mt-1 text-lg sm:text-xl font-bold text-slate-900">{{ $currentShiftLabel }}</div>
            <div class="mt-1 text-[11px] text-slate-500">{{ now()->translatedFormat('l, d F Y') }}</div>
        </div>
    </div>

    {{-- Permission-Based Shortcut Panels per Assigned Booth --}}
    <div class="space-y-3">
        <h2 class="text-base sm:text-lg font-bold text-slate-900">Akses Cepat Booth Penugasan</h2>
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            @forelse($assignedBooths as $booth)
                <div class="min-w-0 rounded-2xl border border-slate-200 bg-white p-4 sm:p-5 shadow-2xs space-y-4">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <span class="shrink-0 rounded-xl bg-slate-900 px-2.5 py-1 text-xs font-bold text-white">{{ $booth->code }}</span>
                            <div class="min-w-0">
                                <h3 class="truncate text-sm sm:text-base font-bold text-slate-900">{{ $booth->name }}</h3>
                                <p class="truncate text-[11px] text-slate-500">{{ $booth->address ?: 'Booth Aktif' }}</p>
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                        {{-- Always available for assigned booth --}}
                        <a href="{{ route('booth.pos', $booth) }}"
                           class="flex items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50/70 p-3.5 transition hover:bg-emerald-100 active:scale-[0.99]">
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-600 text-white text-sm font-bold">POS</span>
                            <div class="min-w-0">
                                <div class="text-sm font-bold text-emerald-900">Kasir POS</div>
                                <div class="text-[11px] text-emerald-700">Buka layar transaksi</div>
                            </div>
                        </a>

                        @if($booth->pivot?->can_restock)
                            <a href="{{ route('booth.inventory', $booth) }}"
                               class="flex items-center gap-3 rounded-xl border border-slate-200 bg-slate-50/80 p-3.5 transition hover:border-emerald-300 hover:bg-white active:scale-[0.99]">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-slate-900 text-white text-xs font-bold">STK</span>
                                <div class="min-w-0">
                                    <div class="text-sm font-bold text-slate-900">Stok &amp; Opname</div>
                                    <div class="text-[11px] text-slate-500">Auto-restock &amp; hitung fisik</div>
                                </div>
                            </a>
                        @endif

                        @if($booth->pivot?->can_record_expense)
                            <a href="{{ route('booth.expenses', $booth) }}"
                               class="flex items-center gap-3 rounded-xl border border-amber-200 bg-amber-50/60 p-3.5 transition hover:bg-amber-100/70 active:scale-[0.99]">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-amber-600 text-white text-xs font-bold">OPS</span>
                                <div class="min-w-0">
                                    <div class="text-sm font-bold text-amber-900">Biaya Operasional</div>
                                    <div class="text-[11px] text-amber-700">Catat gas, es, kemasan</div>
                                </div>
                            </a>
                        @endif
                    </div>
                </div>
            @empty
                <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500">
                    Anda belum memiliki penugasan booth. Hubungi Owner untuk mengatur akses Anda.
                </div>
            @endforelse
        </div>
    </div>

    {{-- Read-Only Jadwal Shift Saya (7 Hari ke Depan) --}}
    <div class="rounded-2xl border border-slate-200 bg-white p-4 sm:p-5 shadow-2xs space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-base sm:text-lg font-bold text-slate-900">Jadwal Shift Saya (7 Hari ke Depan)</h2>
                <p class="text-xs text-slate-500">Jadwal diatur oleh Owner. Hubungi Owner jika memerlukan izin atau tukar shift.</p>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
            <div class="rounded-xl border border-emerald-200 bg-emerald-50/40 p-3.5">
                <div class="text-[11px] font-bold uppercase tracking-wider text-emerald-700">Hari Ini</div>
                @forelse($todayShifts as $s)
                    <div class="mt-1.5 flex items-center justify-between gap-2 text-xs">
                        <span class="font-bold text-slate-900">{{ $s->booth?->code }} · Shift {{ $s->shift_number }}</span>
                        <span class="tabular-nums font-semibold text-emerald-700">{{ $s->timeRangeLabel() }} WIB</span>
                    </div>
                @empty
                    <div class="mt-1 text-xs text-slate-400">Tidak ada jadwal hari ini.</div>
                @endforelse
            </div>

            <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3.5">
                <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Besok</div>
                @forelse($tomorrowShifts as $s)
                    <div class="mt-1.5 flex items-center justify-between gap-2 text-xs">
                        <span class="font-bold text-slate-900">{{ $s->booth?->code }} · Shift {{ $s->shift_number }}</span>
                        <span class="tabular-nums font-semibold text-slate-600">{{ $s->timeRangeLabel() }} WIB</span>
                    </div>
                @empty
                    <div class="mt-1 text-xs text-slate-400">Tidak ada jadwal besok.</div>
                @endforelse
            </div>
        </div>

        @if($upcomingShifts->isNotEmpty())
            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3 pt-1">
                @foreach($upcomingShifts as $s)
                    @php
                        $statusBadge = match($s->status) {
                            'scheduled' => 'bg-emerald-100 text-emerald-800',
                            'swapped' => 'bg-amber-100 text-amber-800',
                            'leave' => 'bg-rose-100 text-rose-700',
                            default => 'bg-slate-200 text-slate-600',
                        };
                    @endphp
                    <div class="flex items-center justify-between gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-xs">
                        <div class="min-w-0">
                            <div class="font-bold text-slate-900">{{ $s->shift_date->translatedFormat('D, d M') }}</div>
                            <div class="text-[11px] text-slate-500">{{ $s->booth?->code }} · Shift {{ $s->shift_number }} ({{ $s->timeRangeLabel() }})</div>
                        </div>
                        <span class="shrink-0 rounded-full px-2 py-0.5 text-[10px] font-bold {{ $statusBadge }}">{{ $s->statusLabel() }}</span>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>
@endsection
