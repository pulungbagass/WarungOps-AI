<!DOCTYPE html>
<html lang="id" class="h-full bg-slate-950">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Daftar Pemilik Usaha — WarungOps AI</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full flex items-center justify-center p-4 bg-gradient-to-br from-slate-950 via-slate-900 to-emerald-950 text-slate-100">
    <div class="w-full max-w-lg space-y-6 my-8">
        <div class="text-center space-y-2">
            <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-emerald-500 text-slate-950 text-xl font-black">W</div>
            <h1 class="text-xl sm:text-2xl lg:text-3xl font-bold tracking-tight">Daftar Akun Pemilik Usaha (Owner)</h1>
            <p class="text-xs text-slate-400">Registrasi publik khusus untuk Pemilik Usaha. Booth pertama (<span class="text-emerald-400 font-semibold">BOOTH-01</span>) dibuat otomatis.</p>
        </div>

        <div class="rounded-2xl border border-slate-800 bg-slate-900/90 p-6 sm:p-8 shadow-2xl">
            @if($errors->any())
                <div class="mb-4 rounded-xl border border-rose-500/40 bg-rose-500/10 px-4 py-3 text-xs text-rose-200 space-y-1">
                    @foreach($errors->all() as $err)
                        <div>• {{ $err }}</div>
                    @endforeach
                </div>
            @endif

            <form method="POST" action="{{ route('register.post') }}" class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1">Nama Pemilik</label>
                        <input type="text" name="name" value="{{ old('name') }}" required
                               placeholder="Budi Santoso"
                               class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-emerald-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1">No. WhatsApp / HP</label>
                        <input type="text" name="phone" value="{{ old('phone') }}"
                               placeholder="0812..."
                               class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-emerald-500 focus:outline-none">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1">Email Login</label>
                    <input type="email" name="email" value="{{ old('email') }}" required
                           placeholder="owner@usahaanda.id"
                           class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-emerald-500 focus:outline-none">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1">Nama Booth Pertama</label>
                        <input type="text" name="business_name" value="{{ old('business_name') }}" required
                               placeholder="Warung Maju Utama"
                               class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-emerald-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1">Mode Usaha</label>
                        <select name="business_mode" required
                                class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-emerald-500 focus:outline-none">
                            <option value="hybrid" @selected(old('business_mode') === 'hybrid')>Hybrid (F&B + Retail)</option>
                            <option value="fnb_kitchen" @selected(old('business_mode') === 'fnb_kitchen')>Dapur F&B</option>
                            <option value="retail_kelontong" @selected(old('business_mode') === 'retail_kelontong')>Retail / Kelontong</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1">Kata Sandi</label>
                        <input type="password" name="password" required minlength="8"
                               class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-emerald-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1">Konfirmasi Sandi</label>
                        <input type="password" name="password_confirmation" required minlength="8"
                               class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white focus:border-emerald-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1">PIN POS (6 Digit)</label>
                        <input type="text" name="pin_code" value="{{ old('pin_code') }}" required maxlength="6" pattern="\d{6}" inputmode="numeric" placeholder="Contoh: 482915"
                               class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white tabular-nums focus:border-emerald-500 focus:outline-none">
                    </div>
                </div>

                <button type="submit"
                        class="w-full rounded-xl bg-emerald-500 py-2.5 text-sm font-bold text-slate-950 hover:bg-emerald-400 active:scale-[0.99] transition shadow-lg shadow-emerald-500/20">
                    Buat Akun Owner & Booth Pertama
                </button>
            </form>
        </div>

        <p class="text-center text-xs text-slate-400">
            Sudah punya akun? <a href="{{ route('login') }}" class="font-semibold text-emerald-400 hover:underline">Masuk di sini</a>
        </p>
    </div>
</body>
</html>
