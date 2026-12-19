@extends('layouts.app')
@section('title', 'Pilih Booth Kerja')

@section('content')
<div class="max-w-5xl mx-auto space-y-5 py-2 sm:space-y-6 sm:py-4">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl lg:text-3xl font-bold tracking-tight text-slate-900">Pilih Workspace Booth</h1>
            <p class="mt-0.5 text-xs sm:text-sm text-slate-500">Halo <strong>{{ auth()->user()->name }}</strong>, silakan pilih booth untuk masuk ke Kasir POS, Restock Lapangan, atau Pengeluaran.</p>
        </div>
        @if(auth()->user()->isOwner())
            <a href="{{ route('owner.dashboard') }}" class="inline-flex min-h-[44px] items-center justify-center rounded-xl border border-slate-200 bg-white px-4 text-xs font-bold text-slate-700 hover:bg-slate-50 sm:min-h-[40px]">
                ← Kembali ke Dashboard Owner
            </a>
        @endif
    </div>

    <div class="grid grid-cols-1 gap-3.5 sm:gap-5 md:grid-cols-2 lg:grid-cols-3">
        @forelse($booths as $b)
            @php
                $rev = (float) ($todayRevenue->get($b->id) ?? 0);
                $holds = (int) ($holdCounts->get($b->id) ?? 0);
            @endphp
            <div class="group flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-4 shadow-xs transition hover:border-emerald-400 hover:shadow-md sm:p-6">
                <div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="rounded-xl bg-slate-900 px-3 py-1 text-xs font-bold text-white">{{ $b->code }}</span>
                        @if($holds > 0)
                            <span class="rounded-full bg-amber-100 px-2.5 py-0.5 text-[11px] font-bold text-amber-800">
                                {{ $holds }} Hold Bill
                            </span>
                        @else
                            <span class="rounded-full bg-emerald-50 px-2.5 py-0.5 text-[11px] font-bold text-emerald-700">
                                Siap Layani
                            </span>
                        @endif
                    </div>

                    <h2 class="text-base sm:text-lg mt-4 font-bold text-slate-900 group-hover:text-emerald-700 transition">{{ $b->name }}</h2>
                    <p class="mt-1 text-xs text-slate-500 line-clamp-2">{{ $b->address ?: 'Lokasi booth aktif' }}</p>

                    <div class="mt-4 grid grid-cols-2 gap-2 rounded-xl bg-slate-50 p-3 text-xs tabular-nums whitespace-nowrap">
                        <div>
                            <div class="text-[10px] uppercase text-slate-400 font-semibold">Omzet Hari Ini</div>
                            <div class="font-bold text-slate-900 mt-0.5">Rp {{ number_format($rev, 0, ',', '.') }}</div>
                        </div>
                        <div>
                            <div class="text-[10px] uppercase text-slate-400 font-semibold">Mode</div>
                            <div class="font-bold text-slate-700 mt-0.5">{{ $b->business_mode }}</div>
                        </div>
                    </div>
                </div>

                <div class="mt-4 grid grid-cols-2 gap-2 sm:mt-5">
                    <a href="{{ route('booth.pos', $b) }}"
                       class="col-span-2 flex min-h-[44px] items-center justify-center rounded-xl bg-emerald-600 text-sm font-bold text-white shadow-xs transition hover:bg-emerald-700 active:scale-95">
                        Masuk Kasir POS →
                    </a>
                    <a href="{{ route('booth.inventory', $b) }}"
                       class="flex min-h-[42px] items-center justify-center rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                        Stok & Restock
                    </a>
                    <a href="{{ route('booth.expenses', $b) }}"
                       class="flex min-h-[42px] items-center justify-center rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                        Pengeluaran
                    </a>
                </div>
            </div>
        @empty
            <div class="col-span-full rounded-2xl border border-dashed border-slate-300 bg-white p-12 text-center">
                <div class="text-base font-bold text-slate-800">Belum Ada Booth Ditugaskan</div>
                <p class="mt-1 text-xs text-slate-500">Hubungi Pemilik Usaha (Owner) untuk menugaskan akun Anda ke minimal 1 booth.</p>
            </div>
        @endforelse
    </div>
</div>
@endsection
