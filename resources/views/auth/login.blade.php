@extends('layouts.auth')
@section('title', 'Masuk')
@section('card_width', 'max-w-md')

@section('content')
<div x-data="{
    email: @js(old('email', '')),
    password: '',
    showPassword: false,
    submitting: false
}">
    <div class="mb-6">
        <div class="inline-flex items-center gap-1.5 rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-bold text-emerald-800 lg:hidden mb-2">
            <span class="h-1.5 w-1.5 rounded-full bg-emerald-600"></span>
            POS &amp; Copilot AI UMKM
        </div>
        <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-slate-900">Masuk ke WarungOps AI</h1>
        <p class="mt-1 text-xs sm:text-sm text-slate-500">Gunakan akun Owner atau Kasir Anda untuk mengakses workspace.</p>
    </div>

    @if(session('status') || session('success'))
        <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-medium text-emerald-800">
            {{ session('status') ?? session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-medium text-rose-700">
            {{ $errors->first() }}
        </div>
    @endif

    <form method="POST" action="{{ route('login.post') }}" @submit="submitting = true" class="space-y-4">
        @csrf
        <div>
            <label for="login-email" class="block text-xs font-semibold text-slate-700 mb-1.5">Email Akun</label>
            <input id="login-email" type="email" name="email" x-model="email" required autofocus autocomplete="email"
                   placeholder="nama@warungops.id"
                   class="min-h-[44px] w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 transition focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 focus:outline-none">
        </div>

        <div>
            <label for="login-password" class="block text-xs font-semibold text-slate-700 mb-1.5">Kata Sandi</label>
            <div class="relative">
                <input id="login-password" :type="showPassword ? 'text' : 'password'" name="password" x-model="password" required autocomplete="current-password"
                       placeholder="Masukkan kata sandi"
                       class="min-h-[44px] w-full rounded-xl border border-slate-200 bg-white pl-3.5 pr-11 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 transition focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 focus:outline-none">
                <button type="button" @click="showPassword = !showPassword"
                        :aria-label="showPassword ? 'Sembunyikan kata sandi' : 'Lihat kata sandi'"
                        class="absolute inset-y-0 right-0 flex w-11 items-center justify-center rounded-r-xl text-slate-400 transition hover:text-slate-700">
                    <svg x-show="!showPassword" class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z"/>
                        <path d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                    </svg>
                    <svg x-show="showPassword" x-cloak class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88"/>
                    </svg>
                </button>
            </div>
        </div>

        <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-600 cursor-pointer select-none">
            <input type="checkbox" name="remember" class="h-4 w-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500/30">
            Ingat sesi saya
        </label>

        <button type="submit"
                :disabled="submitting"
                :data-loading="submitting ? 'true' : null"
                class="min-h-[44px] w-full rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-bold text-white shadow-xs transition hover:bg-emerald-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500/50 active:scale-[0.99] disabled:opacity-60">
            <span x-show="!submitting">Masuk ke Sistem</span>
            <span x-show="submitting" x-cloak>Memverifikasi…</span>
        </button>
    </form>

    {{-- Quick Demo Fillers --}}
    <div class="mt-6 pt-5 border-t border-slate-100 space-y-2.5">
        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Akses Demo Cepat</div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
            <button type="button" @click="email = 'owner@warungops.id'; password = 'password123'"
                    class="rounded-xl border border-slate-200 bg-slate-50/70 px-3 py-2.5 text-left transition hover:border-emerald-300 hover:bg-emerald-50/50 active:scale-[0.99]">
                <div class="text-xs font-bold text-emerald-700">Owner (Budi)</div>
                <div class="text-[11px] text-slate-500 truncate">owner@warungops.id</div>
            </button>
            <button type="button" @click="email = 'siti@warungops.id'; password = 'password123'"
                    class="rounded-xl border border-slate-200 bg-slate-50/70 px-3 py-2.5 text-left transition hover:border-amber-300 hover:bg-amber-50/50 active:scale-[0.99]">
                <div class="text-xs font-bold text-amber-700">Kasir (Siti)</div>
                <div class="text-[11px] text-slate-500 truncate">siti@warungops.id · PIN 123456</div>
            </button>
        </div>
    </div>
</div>
@endsection

@section('footer_links')
    <p>
        Pemilik usaha baru?
        <a href="{{ route('register') }}" class="font-bold text-emerald-600 hover:text-emerald-700 hover:underline">Daftar Akun Owner</a>
        <span class="block mt-1 text-[11px] text-slate-400">(Akun Kasir dibuat oleh Owner melalui Dashboard)</span>
    </p>
@endsection
