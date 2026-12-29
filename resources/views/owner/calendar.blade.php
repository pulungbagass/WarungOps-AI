@extends('layouts.app')
@section('title', 'Kalender Operasional')
@section('page_key', 'owner-calendar')

@section('content')
<div class="space-y-4 sm:space-y-5 min-w-0 w-full" x-data="{ generateModal: false }">
    {{-- Header & Primary Action --}}
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div class="min-w-0">
            <h1 class="text-xl sm:text-2xl lg:text-3xl font-bold tracking-tight text-slate-900">Kalender Operasional</h1>
            <p class="mt-0.5 text-xs text-slate-500 sm:text-sm">Jadwal shift kasir, izin/tukar shift, dan catatan pengingat operasional dalam satu tampilan.</p>
        </div>

        <button type="button" @click="generateModal = true"
                class="inline-flex min-h-[42px] w-full sm:w-auto shrink-0 items-center justify-center gap-1.5 rounded-xl bg-emerald-600 px-4 text-xs font-bold text-white shadow-xs transition hover:bg-emerald-700 active:scale-[0.99]">
            ⚡ Generate Jadwal Shift
        </button>
    </div>

    {{-- Balanced Toolbar --}}
    <div class="rounded-2xl border border-slate-200 bg-white p-3 sm:p-4 shadow-2xs space-y-3">
        {{-- Row 1: Period Title + Prev/Today/Next --}}
        <div class="flex items-center justify-between gap-2">
            <span class="truncate text-sm sm:text-base font-bold text-slate-900">{{ $periodLabel }}</span>
            <div class="inline-flex shrink-0 items-center rounded-xl border border-slate-200 bg-slate-50 p-0.5">
                <a href="{{ route('owner.calendar.index', array_filter(['view' => $viewMode, 'date' => $prevDate, 'booth_id' => $selectedBoothId, 'category' => $categoryFilter])) }}"
                   aria-label="Periode sebelumnya"
                   class="inline-flex min-h-[34px] min-w-[34px] items-center justify-center rounded-lg text-sm font-bold text-slate-600 hover:bg-white hover:text-slate-900">‹</a>
                <a href="{{ route('owner.calendar.index', array_filter(['view' => $viewMode, 'date' => now()->toDateString(), 'booth_id' => $selectedBoothId, 'category' => $categoryFilter])) }}"
                   class="inline-flex min-h-[34px] items-center rounded-lg px-2.5 text-[11px] sm:text-xs font-bold text-slate-700 hover:bg-white">Hari Ini</a>
                <a href="{{ route('owner.calendar.index', array_filter(['view' => $viewMode, 'date' => $nextDate, 'booth_id' => $selectedBoothId, 'category' => $categoryFilter])) }}"
                   aria-label="Periode berikutnya"
                   class="inline-flex min-h-[34px] min-w-[34px] items-center justify-center rounded-lg text-sm font-bold text-slate-600 hover:bg-white hover:text-slate-900">›</a>
            </div>
        </div>

        {{-- Row 2: View Toggle + Booth Filter --}}
        <div class="grid grid-cols-1 gap-2 sm:flex sm:items-center sm:justify-between">
            <div class="grid grid-cols-2 rounded-xl border border-slate-200 bg-slate-50 p-0.5 sm:inline-flex">
                <a href="{{ route('owner.calendar.index', array_filter(['view' => 'week', 'date' => $anchor->toDateString(), 'booth_id' => $selectedBoothId, 'category' => $categoryFilter])) }}"
                   class="inline-flex min-h-[36px] items-center justify-center rounded-lg px-3 text-xs font-bold transition {{ $viewMode === 'week' ? 'bg-white text-emerald-700 shadow-2xs' : 'text-slate-500 hover:text-slate-800' }}">Mingguan</a>
                <a href="{{ route('owner.calendar.index', array_filter(['view' => 'month', 'date' => $anchor->toDateString(), 'booth_id' => $selectedBoothId, 'category' => $categoryFilter])) }}"
                   class="inline-flex min-h-[36px] items-center justify-center rounded-lg px-3 text-xs font-bold transition {{ $viewMode === 'month' ? 'bg-white text-emerald-700 shadow-2xs' : 'text-slate-500 hover:text-slate-800' }}">Bulanan</a>
            </div>

            <form method="GET" action="{{ route('owner.calendar.index') }}" class="w-full sm:w-56">
                <input type="hidden" name="view" value="{{ $viewMode }}">
                <input type="hidden" name="date" value="{{ $anchor->toDateString() }}">
                <input type="hidden" name="category" value="{{ $categoryFilter }}">
                <select name="booth_id" onchange="this.form.submit()"
                        style="font-size: 0.75rem;"
                        class="min-h-[38px] w-full truncate rounded-xl border border-slate-200 bg-slate-50 px-3 font-semibold text-slate-700 focus:border-emerald-500 focus:bg-white focus:outline-none">
                    <option value="">Semua Booth</option>
                    @foreach($booths as $b)
                        <option value="{{ $b->id }}" @selected($selectedBoothId === $b->id)>{{ $b->code }} — {{ $b->name }}</option>
                    @endforeach
                </select>
            </form>
        </div>

        {{-- Row 3: Category Filter Chips --}}
        <div class="flex items-center gap-1.5 overflow-x-auto border-t border-slate-100 pt-2.5 pb-0.5 scrollbar-none sm:flex-wrap">
            @php
                $cats = [
                    'all' => ['label' => 'Semua', 'active' => 'bg-slate-900 text-white border-slate-900'],
                    'shift' => ['label' => 'Shift Kasir', 'active' => 'bg-emerald-600 text-white border-emerald-600'],
                    'leave' => ['label' => 'Izin / Tukar', 'active' => 'bg-amber-600 text-white border-amber-600'],
                    'note' => ['label' => 'Catatan Ops', 'active' => 'bg-sky-600 text-white border-sky-600'],
                ];
            @endphp
            @foreach($cats as $key => $meta)
                <a href="{{ route('owner.calendar.index', array_filter(['view' => $viewMode, 'date' => $anchor->toDateString(), 'booth_id' => $selectedBoothId, 'category' => $key])) }}"
                   class="inline-flex min-h-[32px] shrink-0 whitespace-nowrap items-center rounded-full border px-3 text-xs font-semibold transition {{ $categoryFilter === $key ? $meta['active'] : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50' }}">
                    {{ $meta['label'] }}
                </a>
            @endforeach
        </div>
    </div>

    {{-- ═════════ MOBILE: Compact 7-Column Grid (NO horizontal scroll) + Agenda List ═════════ --}}
    <div class="space-y-4 md:hidden">
        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xs">
            <div class="grid grid-cols-7 border-b border-slate-200 bg-slate-50 text-center text-[10px] font-bold uppercase tracking-wider text-slate-500">
                @foreach(['S', 'S', 'R', 'K', 'J', 'S', 'M'] as $wd)
                    <div class="py-2">{{ $wd }}</div>
                @endforeach
            </div>

            <div class="grid grid-cols-7 divide-x divide-y divide-slate-100">
                @foreach($days as $day)
                    @php
                        $kinds = collect($day['chips'])->pluck('kind')->unique();
                        $hasShift = $kinds->contains('shift');
                        $hasLeave = $kinds->contains('leave') || $kinds->contains('swapped');
                        $hasNote = $kinds->contains('note');
                    @endphp
                    <a href="{{ route('owner.calendar.show', ['date' => $day['date_str']]) }}"
                       class="flex min-h-[52px] flex-col items-center justify-center gap-1 py-1.5 transition active:bg-emerald-50 {{ $day['in_month'] ? 'bg-white' : 'bg-slate-50/70 opacity-50' }}">
                        <span class="inline-flex h-6 w-6 items-center justify-center rounded-full text-xs font-bold {{ $day['is_today'] ? 'bg-emerald-600 text-white' : 'text-slate-700' }}">
                            {{ $day['day_num'] }}
                        </span>
                        <div class="flex items-center justify-center gap-0.5 min-h-[6px]">
                            @if($hasShift)
                                <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                            @endif
                            @if($hasLeave)
                                <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>
                            @endif
                            @if($hasNote)
                                <span class="h-1.5 w-1.5 rounded-full bg-sky-500"></span>
                            @endif
                        </div>
                    </a>
                @endforeach
            </div>
        </div>

        {{-- Mobile Legend --}}
        <div class="flex flex-wrap items-center justify-center gap-3 text-[11px] text-slate-500">
            <span class="inline-flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-emerald-500"></span>Shift</span>
            <span class="inline-flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-amber-500"></span>Izin/Tukar</span>
            <span class="inline-flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-sky-500"></span>Catatan Ops</span>
        </div>

        {{-- Mobile Daily Agenda Cards --}}
        @php
            $agendaDays = collect($days)->filter(function (array $d) use ($viewMode): bool {
                return $viewMode === 'week' || ($d['in_month'] && count($d['chips']) > 0);
            })->values();
        @endphp
        <div class="space-y-2.5">
            @forelse($agendaDays as $day)
                <a href="{{ route('owner.calendar.show', ['date' => $day['date_str']]) }}"
                   class="block rounded-2xl border {{ $day['is_today'] ? 'border-emerald-200 bg-emerald-50/30' : 'border-slate-200 bg-white' }} p-3.5 shadow-2xs transition active:scale-[0.99]">
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <div class="flex items-center gap-2">
                            <span class="inline-flex h-7 min-w-[28px] items-center justify-center rounded-lg px-1.5 text-xs font-bold {{ $day['is_today'] ? 'bg-emerald-600 text-white' : 'bg-slate-100 text-slate-800' }}">
                                {{ $day['day_num'] }}
                            </span>
                            <span class="text-xs font-bold text-slate-800">{{ $day['day_name'] }} · {{ \Carbon\Carbon::parse($day['date_str'])->translatedFormat('d M Y') }}</span>
                        </div>
                        <span class="text-xs font-bold text-slate-400">›</span>
                    </div>

                    @if(count($day['chips']) > 0)
                        <div class="space-y-1">
                            @foreach(array_slice($day['chips'], 0, 4) as $chip)
                                @php
                                    $chipCls = match($chip['kind']) {
                                        'shift' => 'bg-emerald-50 text-emerald-800 border-emerald-200/70',
                                        'swapped' => 'bg-amber-50 text-amber-800 border-amber-200/80',
                                        'leave' => 'bg-rose-50 text-rose-700 border-rose-200/80',
                                        default => 'bg-sky-50 text-sky-800 border-sky-200/80',
                                    };
                                @endphp
                                <div class="truncate rounded-lg border px-2 py-1 text-[11px] font-semibold {{ $chipCls }}">
                                    {{ $chip['label'] }}
                                </div>
                            @endforeach
                            @if(count($day['chips']) > 4)
                                <div class="pt-0.5 text-[11px] font-bold text-slate-500">+{{ count($day['chips']) - 4 }} aktivitas lainnya</div>
                            @endif
                        </div>
                    @else
                        <div class="text-[11px] text-slate-400">Tidak ada jadwal atau catatan.</div>
                    @endif
                </a>
            @empty
                <div class="rounded-2xl border border-dashed border-slate-200 bg-white p-6 text-center text-xs text-slate-500">
                    Belum ada jadwal atau catatan pada periode ini. Klik tanggal di atas untuk menambah shift.
                </div>
            @endforelse
        </div>
    </div>

    {{-- ═════════ DESKTOP & TABLET: Full 7-Column Calendar Grid ═════════ --}}
    <div class="hidden md:block overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xs">
        <div class="grid grid-cols-7 border-b border-slate-200 bg-slate-50 text-center text-[11px] font-bold uppercase tracking-wider text-slate-500">
            @foreach(['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as $wd)
                <div class="py-2.5">{{ $wd }}</div>
            @endforeach
        </div>

        <div class="grid grid-cols-7 divide-x divide-y divide-slate-100">
            @foreach($days as $day)
                <a href="{{ route('owner.calendar.show', ['date' => $day['date_str']]) }}"
                   class="group flex min-h-[112px] min-w-0 flex-col gap-1 p-2 transition hover:bg-emerald-50/40 {{ $day['in_month'] ? 'bg-white' : 'bg-slate-50/70 opacity-60' }}">
                    <div class="flex items-center justify-between">
                        <span class="inline-flex h-6 min-w-[24px] items-center justify-center rounded-full px-1 text-xs font-bold {{ $day['is_today'] ? 'bg-emerald-600 text-white' : 'text-slate-700 group-hover:text-emerald-700' }}">
                            {{ $day['day_num'] }}
                        </span>
                        @if($viewMode === 'week')
                            <span class="text-[10px] font-semibold text-slate-400">{{ $day['day_name'] }}</span>
                        @endif
                    </div>

                    <div class="mt-0.5 space-y-1 min-w-0">
                        @foreach($day['visible_chips'] as $chip)
                            @php
                                $chipCls = match($chip['kind']) {
                                    'shift' => 'bg-emerald-50 text-emerald-800 border-emerald-200/70',
                                    'swapped' => 'bg-amber-50 text-amber-800 border-amber-200/80',
                                    'leave' => 'bg-rose-50 text-rose-700 border-rose-200/80',
                                    default => 'bg-sky-50 text-sky-800 border-sky-200/80',
                                };
                            @endphp
                            <div class="truncate rounded-md border px-1.5 py-0.5 text-[10px] font-semibold leading-tight {{ $chipCls }}">
                                {{ $chip['label'] }}
                            </div>
                        @endforeach
                        @if($day['overflow_count'] > 0)
                            <div class="px-1 text-[10px] font-bold text-slate-500">+{{ $day['overflow_count'] }} lainnya</div>
                        @endif
                    </div>
                </a>
            @endforeach
        </div>
    </div>

    {{-- Modal: Quick Auto-Generate Jadwal Shift --}}
    <x-modal show="generateModal" panel="w-full max-w-lg rounded-2xl bg-white p-5 shadow-2xl sm:p-6">
        <div class="mb-4 flex items-center justify-between border-b border-slate-100 pb-3">
            <div>
                <h3 class="text-base sm:text-lg font-bold text-slate-900">Generate Jadwal Shift Otomatis</h3>
                <p class="text-xs text-slate-500">Membagi jam operasional rata ke kasir aktif yang ditugaskan di booth.</p>
            </div>
            <button type="button" @click="generateModal = false" class="rounded-lg px-2 py-1 text-xl text-slate-400 hover:bg-slate-100 hover:text-slate-700">×</button>
        </div>

        <form method="POST" action="{{ route('owner.shifts.generate') }}" class="space-y-3.5 text-sm">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Booth Target</label>
                    <select name="booth_id" required class="min-h-[42px] w-full rounded-xl border border-slate-200 px-3 text-xs font-semibold">
                        @foreach($booths as $b)
                            <option value="{{ $b->id }}" @selected($selectedBoothId === $b->id)>{{ $b->code }} — {{ $b->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Durasi</label>
                    <select name="days" required class="min-h-[42px] w-full rounded-xl border border-slate-200 px-3 text-xs font-semibold">
                        <option value="7">7 Hari (1 Minggu)</option>
                        <option value="30">30 Hari (1 Bulan)</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Tanggal Mulai</label>
                    <input type="date" name="start_date" value="{{ now()->toDateString() }}" required
                           class="min-h-[42px] w-full rounded-xl border border-slate-200 px-3 text-xs">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Jam Buka</label>
                    <input type="time" name="open_time" value="08:00" required
                           class="min-h-[42px] w-full rounded-xl border border-slate-200 px-3 text-xs">
                </div>
            </div>

            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Total Jam/Hari</label>
                    <input type="number" name="total_hours_per_day" value="14" min="1" max="24" required
                           class="min-h-[42px] w-full rounded-xl border border-slate-200 px-3 text-xs">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Jumlah Shift</label>
                    <input type="number" name="shift_count" value="2" min="1" max="6" required
                           class="min-h-[42px] w-full rounded-xl border border-slate-200 px-3 text-xs">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Overlap (Menit)</label>
                    <input type="number" name="overlap_minutes" value="30" min="0" max="120" required
                           class="min-h-[42px] w-full rounded-xl border border-slate-200 px-3 text-xs">
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-2">
                <button type="button" @click="generateModal = false" class="min-h-[40px] rounded-xl border border-slate-200 px-4 text-xs font-semibold text-slate-700 hover:bg-slate-50">Batal</button>
                <button type="submit" class="min-h-[40px] rounded-xl bg-emerald-600 px-4 text-xs font-bold text-white hover:bg-emerald-700">Buat Jadwal</button>
            </div>
        </form>
    </x-modal>
</div>
@endsection
