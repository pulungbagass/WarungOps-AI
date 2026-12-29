@extends('layouts.app')
@section('title', 'AI Par Level Stok')
@section('page_key', 'owner-par-levels')

@section('content')
<div class="space-y-5 min-w-0 w-full" x-data="parLevelWorkspace({
    selectedBoothId: {{ $selectedBoothId ? $selectedBoothId : 'null' }},
    analyzeBoothId: {{ $analyzeBoothId ? $analyzeBoothId : 'null' }}
})">
    {{-- Header --}}
    <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
        <div class="min-w-0">
            <div class="inline-flex items-center gap-1.5 rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-bold text-emerald-800">
                <span class="h-1.5 w-1.5 rounded-full bg-emerald-600"></span>
                Gemini AI Supply Chain Planner
            </div>
            <h1 class="mt-1.5 text-xl sm:text-2xl lg:text-3xl font-bold tracking-tight text-slate-900">Rekomendasi Par Level Stok</h1>
            <p class="mt-0.5 text-xs text-slate-500 sm:text-sm">Analisis pemakaian 21 hari terakhir untuk menentukan target stok ideal di setiap booth.</p>
        </div>

        {{-- Action Toolbar --}}
        <div class="w-full min-w-0 rounded-2xl border border-slate-200 bg-white p-2.5 shadow-2xs lg:w-auto lg:max-w-full">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center min-w-0">
                <div class="flex min-w-0 w-full items-center gap-2 sm:w-auto sm:flex-1">
                    <span class="shrink-0 pl-1 text-[11px] font-bold uppercase tracking-wider text-slate-400">Booth</span>
                    <select x-model="analyzeBoothId"
                            class="min-h-[42px] w-full min-w-0 max-w-full truncate rounded-xl border border-slate-200 bg-slate-50 px-3 text-xs font-semibold text-slate-800 focus:border-emerald-500 focus:bg-white focus:outline-none">
                        @foreach($booths as $b)
                            <option value="{{ $b->id }}">{{ $b->code }} — {{ $b->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto shrink-0">
                    <button type="button"
                            @click="runParRecommender()"
                            :disabled="$store.aiTasks.par.loading || !analyzeBoothId"
                            class="inline-flex min-h-[42px] flex-1 sm:flex-none items-center justify-center gap-1.5 whitespace-nowrap rounded-xl bg-slate-900 px-3.5 text-xs font-bold text-white transition hover:bg-slate-800 active:scale-95 disabled:opacity-50"
                            :data-loading="$store.aiTasks.par.loading ? 'true' : null">
                        <span x-show="!$store.aiTasks.par.loading">✨ Minta Rekomendasi AI</span>
                        <span x-show="$store.aiTasks.par.loading" x-text="$store.aiTasks.parStatusLabel"></span>
                    </button>

                    <template x-if="$store.aiTasks.par.result && $store.aiTasks.par.result.recommendations?.length > 0">
                        <form method="POST" :action="`/owner/booths/${$store.aiTasks.par.boothId || analyzeBoothId}/apply-all-par`" class="flex-1 sm:flex-none">
                            @csrf
                            <button type="submit"
                                    class="inline-flex min-h-[42px] w-full sm:w-auto items-center justify-center whitespace-nowrap rounded-xl bg-emerald-600 px-3.5 text-xs font-bold text-white transition hover:bg-emerald-700 active:scale-95">
                                ✓ Terapkan Semua
                            </button>
                        </form>
                    </template>

                    @if($analyzeBoothId && $stats['ai_suggested_count'] > 0)
                        <template x-if="!$store.aiTasks.par.result">
                            <form method="POST" action="{{ route('owner.ai.par.apply_all', $selectedBoothId ?? $analyzeBoothId) }}" class="flex-1 sm:flex-none">
                                @csrf
                                <button type="submit"
                                        class="inline-flex min-h-[42px] w-full sm:w-auto items-center justify-center whitespace-nowrap rounded-xl bg-emerald-600 px-3.5 text-xs font-bold text-white transition hover:bg-emerald-700 active:scale-95">
                                    ✓ Terapkan Semua
                                </button>
                            </form>
                        </template>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- Booth Filter Pills (1 baris scroll horizontal di mobile, wrap di tablet/desktop) --}}
    <div class="-mx-3 flex items-center gap-1.5 overflow-x-auto px-3 pb-1 scrollbar-none sm:mx-0 sm:flex-wrap sm:px-0">
        <a href="{{ route('owner.par_levels.index') }}"
           class="inline-flex min-h-[38px] shrink-0 whitespace-nowrap items-center rounded-full border px-3.5 text-xs font-semibold transition {{ !$selectedBoothId ? 'border-slate-900 bg-slate-900 text-white shadow-2xs' : 'border-slate-200 bg-white text-slate-600 hover:border-slate-300 hover:bg-slate-50' }}">
            Semua Booth ({{ $booths->count() }})
        </a>
        @foreach($booths as $b)
            <a href="{{ route('owner.par_levels.index', ['booth_id' => $b->id]) }}"
               class="inline-flex min-h-[38px] shrink-0 whitespace-nowrap items-center gap-1.5 rounded-full border px-3.5 text-xs font-semibold transition {{ $selectedBoothId === $b->id ? 'border-emerald-600 bg-emerald-600 text-white shadow-2xs' : 'border-slate-200 bg-white text-slate-600 hover:border-slate-300 hover:bg-slate-50' }}">
                <span class="font-bold">{{ $b->code }}</span>
                <span class="hidden sm:inline opacity-80">· {{ $b->name }}</span>
            </a>
        @endforeach
    </div>

    {{-- Summary Stat Cards --}}
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3 sm:gap-4">
        <div class="min-w-0 rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs">
            <div class="text-xs font-medium text-slate-500">Total Bahan Dianalisis</div>
            <div class="mt-1 text-2xl font-bold text-slate-900 tabular-nums"
                 x-data="animatedNumber({{ (int) $stats['total_items'] }}, '', ' Item')" x-text="formatted">{{ $stats['total_items'] }} Item</div>
            <div class="mt-1 text-[11px] text-slate-500">{{ $selectedBooth ? $selectedBooth->name : 'Semua Booth Aktif' }}</div>
        </div>

        <div class="min-w-0 rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs">
            <div class="text-xs font-medium text-slate-500">Saran Par Level AI Tersedia</div>
            <div class="mt-1 text-2xl font-bold text-emerald-600 tabular-nums"
                 x-text="$store.aiTasks.par.result ? $store.aiTasks.par.result.recommendations.length + ' Item' : '{{ $stats['ai_suggested_count'] }} Item'">
                {{ $stats['ai_suggested_count'] }} Item
            </div>
            <div class="mt-1 text-[11px] text-slate-500">Siap diterapkan 1-klik</div>
        </div>

        <div class="min-w-0 rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs">
            <div class="text-xs font-medium text-slate-500">Stok di Bawah Par Level</div>
            <div class="mt-1 text-2xl font-bold tabular-nums {{ $stats['below_par_count'] > 0 ? 'text-rose-600' : 'text-emerald-600' }}"
                 x-data="animatedNumber({{ (int) $stats['below_par_count'] }}, '', ' Item')" x-text="formatted">
                {{ $stats['below_par_count'] }} Item
            </div>
            <div class="mt-1 text-[11px] text-slate-500">Perlu restock dari Gudang</div>
        </div>
    </div>

    {{-- Progressive Loading Skeleton --}}
    <template x-if="$store.aiTasks.par.loading">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs space-y-4">
            <div class="inline-flex items-center gap-2 rounded-full bg-emerald-100/80 px-3 py-1 text-xs font-semibold text-emerald-800">
                <span class="h-2 w-2 animate-ping rounded-full bg-emerald-600"></span>
                <span x-text="$store.aiTasks.parStatusLabel"></span>
            </div>
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3 animate-pulse">
                <div class="h-44 rounded-2xl bg-slate-100"></div>
                <div class="h-44 rounded-2xl bg-slate-100"></div>
                <div class="h-44 rounded-2xl bg-slate-100"></div>
            </div>
        </div>
    </template>

    {{-- Live AI Recommendations (Card Grid) --}}
    <template x-if="!$store.aiTasks.par.loading && $store.aiTasks.par.result">
        <div class="space-y-4 min-w-0 w-full">
            <div class="flex flex-wrap items-center justify-between gap-2.5 rounded-2xl border border-emerald-200 bg-emerald-50/90 px-4 py-3 text-xs text-emerald-900 shadow-2xs">
                <div class="min-w-0 flex-1 break-words [overflow-wrap:anywhere] leading-relaxed font-medium"
                     x-text="$store.aiTasks.par.result.summary_note"></div>
                <button type="button"
                        x-show="!$store.aiTasks.par.typingDone"
                        @click="$store.aiTasks.skipParAnimation()"
                        class="min-h-[36px] shrink-0 rounded-xl border border-emerald-300 bg-white px-3 py-1.5 text-xs font-semibold text-emerald-800 transition hover:bg-emerald-100">
                    Tampilkan Langsung
                </button>
            </div>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                <template x-for="(item, idx) in $store.aiTasks.par.result.recommendations" :key="item.booth_stock_id">
                    <div x-show="idx < $store.aiTasks.par.revealedCount"
                         x-transition:enter="transition ease-out duration-250"
                         x-transition:enter-start="opacity-0 translate-y-2 scale-[0.99]"
                         x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                         class="min-w-0 flex flex-col justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs transition hover:shadow-md">
                        <div class="space-y-3 min-w-0">
                            <div class="flex items-start justify-between gap-2">
                                <h3 class="min-w-0 text-sm font-bold text-slate-900 break-words" x-text="item.ingredient_name"></h3>
                                <span class="shrink-0 rounded-full bg-emerald-100 px-2.5 py-0.5 text-[10px] font-bold text-emerald-800">Rekomendasi AI</span>
                            </div>

                            <div class="grid grid-cols-2 gap-2">
                                <div class="rounded-xl bg-slate-50 px-3 py-2">
                                    <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">Par Aktif</div>
                                    <div class="mt-0.5 text-sm font-bold tabular-nums text-slate-700" x-text="item.current_par_display"></div>
                                </div>
                                <div class="rounded-xl bg-emerald-50/80 border border-emerald-100 px-3 py-2">
                                    <div class="text-[10px] font-semibold uppercase tracking-wider text-emerald-700">Saran Par AI</div>
                                    <div class="mt-0.5 text-sm font-extrabold tabular-nums text-emerald-700" x-text="item.suggested_par_display"></div>
                                </div>
                            </div>

                            <div class="rounded-xl border border-slate-100 bg-slate-50/70 p-3">
                                <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Alasan Analisis AI</div>
                                <p class="text-xs leading-relaxed text-slate-600 break-words [overflow-wrap:anywhere]"
                                   x-text="$store.aiTasks.par.reasonTexts[item.booth_stock_id] ?? ''"></p>
                            </div>
                        </div>

                        <form method="POST" :action="`/owner/booth-stocks/${item.booth_stock_id}/apply-par`" class="pt-1">
                            @csrf
                            <button type="submit"
                                    class="min-h-[40px] w-full rounded-xl bg-emerald-600 px-4 text-xs font-bold text-white transition hover:bg-emerald-700 active:scale-[0.99]">
                                Terapkan Par AI
                            </button>
                        </form>
                    </div>
                </template>
            </div>
        </div>
    </template>

    {{-- Saved / Initial Booth Stocks (Card Grid) --}}
    <template x-if="!$store.aiTasks.par.loading && !$store.aiTasks.par.result">
        <div class="space-y-3 min-w-0 w-full">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-sm sm:text-base font-bold text-slate-900">Daftar Stok & Par Level Booth</h2>
                <span class="text-xs text-slate-500">Klik <strong>✨ Minta Rekomendasi AI</strong> untuk analisis terbaru.</span>
            </div>

            @if($stocks->isNotEmpty())
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                    @foreach($stocks as $s)
                        <div class="min-w-0 flex flex-col justify-between gap-3 rounded-2xl border {{ $s['is_below_par'] ? 'border-rose-200 bg-rose-50/20' : 'border-slate-200 bg-white' }} p-4 shadow-2xs transition hover:shadow-md">
                            <div class="space-y-3 min-w-0">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <h3 class="text-sm font-bold text-slate-900 break-words">{{ $s['ingredient_name'] }}</h3>
                                        <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-[11px] text-slate-500">
                                            <span>{{ $s['sku'] }}</span>
                                            <span>·</span>
                                            <span class="rounded bg-slate-100 px-1.5 py-0.5 font-semibold text-slate-700">{{ $s['booth_code'] }}</span>
                                        </div>
                                    </div>
                                    <span class="shrink-0 rounded-full px-2.5 py-0.5 text-[10px] font-bold {{ $s['is_below_par'] ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-700' }}">
                                        {{ $s['is_below_par'] ? 'Di Bawah Par' : 'Stok Aman' }}
                                    </span>
                                </div>

                                <div class="grid grid-cols-2 gap-2 tabular-nums">
                                    <div class="rounded-xl bg-slate-50 px-3 py-2">
                                        <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">Stok Saat Ini</div>
                                        <div class="mt-0.5 text-sm font-bold {{ $s['is_below_par'] ? 'text-rose-600' : 'text-slate-800' }}">{{ $s['current_display'] }}</div>
                                    </div>
                                    <div class="rounded-xl bg-slate-50 px-3 py-2">
                                        <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">Par Aktif</div>
                                        <div class="mt-0.5 text-sm font-bold text-slate-700">{{ $s['par_display'] }}</div>
                                    </div>
                                </div>

                                <div class="flex items-center justify-between rounded-xl border {{ $s['has_ai_suggestion'] ? 'border-emerald-200 bg-emerald-50/70' : 'border-slate-100 bg-slate-50/60' }} px-3 py-2.5 tabular-nums">
                                    <div>
                                        <div class="text-[10px] font-bold uppercase tracking-wider {{ $s['has_ai_suggestion'] ? 'text-emerald-700' : 'text-slate-400' }}">Saran Par AI</div>
                                        <div class="text-sm font-extrabold {{ $s['has_ai_suggestion'] ? 'text-emerald-700' : 'text-slate-400' }}">
                                            {{ $s['ai_suggested_display'] ?? 'Belum ada' }}
                                        </div>
                                    </div>
                                    @if($s['diff_display'] !== null)
                                        <span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold {{ $s['diff_positive'] ? 'bg-emerald-100 text-emerald-700' : ($s['diff_negative'] ? 'bg-amber-100 text-amber-700' : 'bg-slate-200 text-slate-600') }}">
                                            {{ $s['diff_display'] }}
                                        </span>
                                    @endif
                                </div>
                            </div>

                            @if($s['has_ai_suggestion'])
                                <form method="POST" action="{{ route('owner.ai.par.apply', $s['id']) }}">
                                    @csrf
                                    <button type="submit"
                                            class="min-h-[40px] w-full rounded-xl bg-emerald-600 px-4 text-xs font-bold text-white transition hover:bg-emerald-700 active:scale-[0.99]">
                                        Terapkan Saran AI
                                    </button>
                                </form>
                            @else
                                <div class="rounded-xl border border-dashed border-slate-200 py-2 text-center text-[11px] text-slate-400">
                                    Jalankan analisis AI untuk melihat saran
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @else
                <div class="rounded-2xl border border-dashed border-slate-200 bg-white p-10 text-center text-xs text-slate-500">
                    Belum ada daftar stok bahan untuk booth yang dipilih.
                </div>
            @endif
        </div>
    </template>
</div>
@endsection

@push('scripts')
<script>
    function parLevelWorkspace(cfg) {
        return {
            selectedBoothId: cfg.selectedBoothId,
            analyzeBoothId: cfg.analyzeBoothId,

            init() {
                const tasks = Alpine.store('aiTasks');
                if (tasks) {
                    tasks.consumePendingParIfOnPage();
                    if (tasks.par.boothId) {
                        this.analyzeBoothId = tasks.par.boothId;
                    }
                }
            },

            runParRecommender() {
                if (!this.analyzeBoothId) return;
                Alpine.store('aiTasks')?.startPar(this.analyzeBoothId);
            }
        };
    }
</script>
@endpush
