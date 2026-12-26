@extends('layouts.auth')
@section('title', 'Daftar Pemilik Usaha')
@section('container_width', 'max-w-5xl')
@section('card_width', 'max-w-xl')
@section('aside_heading', 'Mulai kelola seluruh cabang dan stok gudang Anda dalam hitungan menit.')
@section('aside_subtitle', 'Pendaftaran publik khusus untuk Pemilik Usaha. Booth pertama (BOOTH-01) dan gudang utama langsung siap digunakan.')

@section('content')
<div x-data="{
    showPassword: false,
    showConfirm: false,
    submitting: false
}">
    <div class="mb-5">
        <div class="inline-flex items-center gap-1.5 rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-bold text-emerald-800 mb-2">
            <span class="h-1.5 w-1.5 rounded-full bg-emerald-600"></span>
            Registrasi Owner · Otomatis Buat BOOTH-01
        </div>
        <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-slate-900">Daftar Akun Pemilik Usaha</h1>
        <p class="mt-1 text-xs sm:text-sm text-slate-500">Lengkapi data pemilik dan booth pertama Anda untuk memulai.</p>
    </div>

    @if($errors->any())
        <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-medium text-rose-700 space-y-1">
            @foreach($errors->all() as $err)
                <div>• {{ $err }}</div>
            @endforeach
        </div>
    @endif

    <form method="POST" action="{{ route('register.post') }}" @submit="submitting = true" class="space-y-5">
        @csrf

        {{-- Section 1: Data Pemilik --}}
        <div class="space-y-3">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">1. Informasi Pemilik</div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                <div>
                    <label for="reg-name" class="block text-xs font-semibold text-slate-700 mb-1.5">Nama Pemilik</label>
                    <input id="reg-name" type="text" name="name" value="{{ old('name') }}" required autocomplete="name"
                           placeholder="Budi Santoso"
                           class="min-h-[44px] w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 transition focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 focus:outline-none">
                </div>
                <div>
                    <label for="reg-phone" class="block text-xs font-semibold text-slate-700 mb-1.5">No. WhatsApp / HP</label>
                    <input id="reg-phone" type="text" name="phone" value="{{ old('phone') }}" autocomplete="tel"
                           placeholder="0812..."
                           class="min-h-[44px] w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 transition focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 focus:outline-none">
                </div>
            </div>

            <div>
                <label for="reg-email" class="block text-xs font-semibold text-slate-700 mb-1.5">Email Login</label>
                <input id="reg-email" type="email" name="email" value="{{ old('email') }}" required autocomplete="email"
                       placeholder="owner@usahaanda.id"
                       class="min-h-[44px] w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 transition focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 focus:outline-none">
            </div>
        </div>

        {{-- Section 2: Booth Pertama --}}
        <div class="space-y-3 pt-4 border-t border-slate-100">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">2. Pengaturan Booth Pertama (BOOTH-01)</div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                <div>
                    <label for="reg-booth" class="block text-xs font-semibold text-slate-700 mb-1.5">Nama Booth Pertama</label>
                    <input id="reg-booth" type="text" name="business_name" value="{{ old('business_name') }}" required
                           placeholder="Warung Maju Utama"
                           class="min-h-[44px] w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 transition focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 focus:outline-none">
                </div>
                <div>
                    <label for="reg-mode" class="block text-xs font-semibold text-slate-700 mb-1.5">Mode Usaha</label>
                    <select id="reg-mode" name="business_mode" required
                            class="min-h-[44px] w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-900 transition focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 focus:outline-none">
                        <option value="hybrid" @selected(old('business_mode') === 'hybrid')>Hybrid (F&amp;B + Retail)</option>
                        <option value="fnb_kitchen" @selected(old('business_mode') === 'fnb_kitchen')>Dapur F&amp;B</option>
                        <option value="retail_kelontong" @selected(old('business_mode') === 'retail_kelontong')>Retail / Kelontong</option>
                    </select>
                </div>
            </div>
        </div>

        {{-- Section 3: Keamanan Akun & PIN POS --}}
        <div class="space-y-3 pt-4 border-t border-slate-100">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">3. Keamanan &amp; PIN Kasir</div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                <div>
                    <label for="reg-password" class="block text-xs font-semibold text-slate-700 mb-1.5">Kata Sandi</label>
                    <div class="relative">
                        <input id="reg-password" :type="showPassword ? 'text' : 'password'" name="password" required minlength="8" autocomplete="new-password"
                               placeholder="Min. 8 karakter"
                               class="min-h-[44px] w-full rounded-xl border border-slate-200 bg-white pl-3.5 pr-10 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 transition focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 focus:outline-none">
                        <button type="button" @click="showPassword = !showPassword"
                                :aria-label="showPassword ? 'Sembunyikan kata sandi' : 'Lihat kata sandi'"
                                class="absolute inset-y-0 right-0 flex w-10 items-center justify-center rounded-r-xl text-slate-400 hover:text-slate-700">
                            <svg x-show="!showPassword" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z"/>
                                <path d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                            </svg>
                            <svg x-show="showPassword" x-cloak class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88"/>
                            </svg>
                        </button>
                    </div>
                </div>

                <div>
                    <label for="reg-password-confirm" class="block text-xs font-semibold text-slate-700 mb-1.5">Konfirmasi Sandi</label>
                    <div class="relative">
                        <input id="reg-password-confirm" :type="showConfirm ? 'text' : 'password'" name="password_confirmation" required minlength="8" autocomplete="new-password"
                               placeholder="Ulangi sandi"
                               class="min-h-[44px] w-full rounded-xl border border-slate-200 bg-white pl-3.5 pr-10 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 transition focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 focus:outline-none">
                        <button type="button" @click="showConfirm = !showConfirm"
                                :aria-label="showConfirm ? 'Sembunyikan konfirmasi sandi' : 'Lihat konfirmasi sandi'"
                                class="absolute inset-y-0 right-0 flex w-10 items-center justify-center rounded-r-xl text-slate-400 hover:text-slate-700">
                            <svg x-show="!showConfirm" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z"/>
                                <path d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                            </svg>
                            <svg x-show="showConfirm" x-cloak class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88"/>
                            </svg>
                        </button>
                    </div>
                </div>

                <div>
                    <label for="reg-pin" class="block text-xs font-semibold text-slate-700 mb-1.5">PIN POS (6 Digit)</label>
                    <input id="reg-pin" type="text" name="pin_code" value="{{ old('pin_code') }}" required maxlength="6" pattern="\d{6}" inputmode="numeric" placeholder="482915"
                           class="min-h-[44px] w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-900 tabular-nums placeholder:text-slate-400 transition focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 focus:outline-none">
                </div>
            </div>
        </div>

        <button type="submit"
                :disabled="submitting"
                :data-loading="submitting ? 'true' : null"
                class="min-h-[44px] w-full rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-bold text-white shadow-xs transition hover:bg-emerald-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500/50 active:scale-[0.99] disabled:opacity-60">
            <span x-show="!submitting">Buat Akun Owner &amp; Booth Pertama</span>
            <span x-show="submitting" x-cloak>Mendaftarkan Akun…</span>
        </button>
    </form>
</div>
@endsection

@section('footer_links')
    <p>
        Sudah punya akun?
        <a href="{{ route('login') }}" class="font-bold text-emerald-600 hover:text-emerald-700 hover:underline">Masuk di sini</a>
    </p>
@endsection
