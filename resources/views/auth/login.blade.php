<!DOCTYPE html>
<html lang="id" class="h-full bg-slate-950">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk — WarungOps AI</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full flex items-center justify-center p-4 bg-gradient-to-br from-slate-950 via-slate-900 to-emerald-950 text-slate-100">
    <div class="w-full max-w-md space-y-6" x-data="{ email: '{{ old('email') }}', password: '' }">
        <div class="text-center space-y-2">
            <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-emerald-500 text-slate-950 text-2xl font-black shadow-lg shadow-emerald-500/20">
                W
            </div>
            <h1 class="text-xl sm:text-2xl lg:text-3xl font-bold tracking-tight">WarungOps <span class="text-emerald-400">AI</span></h1>
            <p class="text-sm text-slate-400">POS Multi-Booth, Gudang Terpusat & Copilot AI UMKM</p>
        </div>

        <div class="rounded-2xl border border-slate-800 bg-slate-900/90 p-6 sm:p-8 shadow-2xl backdrop-blur">
            @if($errors->any())
                <div class="mb-4 rounded-xl border border-rose-500/40 bg-rose-500/10 px-4 py-3 text-xs text-rose-200">
                    {{ $errors->first() }}
                </div>
            @endif

            <form method="POST" action="{{ route('login.post') }}" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">Email Akun</label>
                    <input type="email" name="email" x-model="email" required autofocus
                           placeholder="nama@warungops.id"
                           class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white placeholder:text-slate-500 focus:border-emerald-500 focus:outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">Kata Sandi</label>
                    <input type="password" name="password" x-model="password" required
                           placeholder="••••••••"
                           class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white placeholder:text-slate-500 focus:border-emerald-500 focus:outline-none">
                </div>

                <label class="flex items-center gap-2 text-xs text-slate-400">
                    <input type="checkbox" name="remember" class="rounded border-slate-700 bg-slate-950 text-emerald-500 focus:ring-0">
                    Ingat sesi saya
                </label>

                <button type="submit"
                        class="w-full rounded-xl bg-emerald-500 py-2.5 text-sm font-bold text-slate-950 hover:bg-emerald-400 active:scale-[0.99] transition shadow-lg shadow-emerald-500/20">
                    Masuk ke Sistem
                </button>
            </form>

            {{-- Quick Demo Fillers --}}
            <div class="mt-6 pt-5 border-t border-slate-800 space-y-2.5">
                <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Akses Demo Cepat</div>
                <div class="grid grid-cols-2 gap-2">
                    <button type="button" @click="email = 'owner@warungops.id'; password = 'password123'"
                            class="rounded-xl border border-slate-700 bg-slate-800/70 px-3 py-2 text-left hover:border-emerald-500/60 active:scale-95 transition">
                        <div class="text-xs font-bold text-emerald-400">Owner (Budi)</div>
                        <div class="text-[10px] text-slate-400">owner@warungops.id</div>
                    </button>
                    <button type="button" @click="email = 'siti@warungops.id'; password = 'password123'"
                            class="rounded-xl border border-slate-700 bg-slate-800/70 px-3 py-2 text-left hover:border-amber-500/60 active:scale-95 transition">
                        <div class="text-xs font-bold text-amber-400">Kasir (Siti)</div>
                        <div class="text-[10px] text-slate-400">siti@warungops.id · PIN 123456</div>
                    </button>
                </div>
            </div>
        </div>

        <p class="text-center text-xs text-slate-400">
            Pemilik usaha baru?
            <a href="{{ route('register') }}" class="font-semibold text-emerald-400 hover:underline">Daftar Akun Owner</a>
            <span class="block mt-1 text-[11px] text-slate-500">(Akun Kasir dibuat oleh Owner melalui Dashboard)</span>
        </p>
    </div>
</body>
</html>
