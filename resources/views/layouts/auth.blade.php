<!DOCTYPE html>
<html lang="id" class="h-full bg-slate-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#059669">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" type="image/x-icon" href="{{ asset('restorant.ico') }}?v=2">
    <title>@yield('title', 'Masuk') — WarungOps AI</title>
    <script>
        (function () {
            try {
                if (localStorage.getItem('warungops_theme') === 'dark') {
                    document.documentElement.classList.add('dark');
                }
            } catch (e) {}
        })();
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full font-sans text-slate-800 antialiased bg-slate-50">
    <div class="relative min-h-screen min-h-dvh flex flex-col justify-center py-6 px-4 sm:px-6 lg:px-8">
        {{-- Subtle background accent matching Dashboard gradient --}}
        <div class="pointer-events-none fixed inset-0 -z-10 bg-gradient-to-br from-slate-50 via-white to-emerald-50/50" aria-hidden="true"></div>

        {{-- Compact Theme Switcher --}}
        <button type="button" x-data @click="$store.theme.toggle()"
                :aria-label="$store.theme.isDark ? 'Ganti ke mode terang' : 'Ganti ke mode gelap'"
                class="fixed top-4 right-4 z-20 inline-flex h-10 w-10 items-center justify-center rounded-xl border border-slate-200 bg-white/90 text-slate-600 shadow-2xs backdrop-blur transition hover:bg-slate-100 hover:text-slate-900">
            <svg x-show="$store.theme.isDark" x-cloak class="h-[18px] w-[18px] text-amber-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/>
            </svg>
            <svg x-show="!$store.theme.isDark" class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>
            </svg>
        </button>

        <div class="mx-auto w-full @yield('container_width', 'max-w-5xl')">
            <div class="grid grid-cols-1 items-center gap-6 lg:grid-cols-12 lg:gap-10">
                {{-- Left Brand & Value Prop Panel (compact header on mobile, balanced panel on lg+) --}}
                <div class="lg:col-span-5 space-y-5 text-center lg:text-left">
                    <a href="{{ route('home') }}" class="inline-flex items-center gap-3 group">
                        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-emerald-600 text-lg font-bold text-white shadow-xs transition group-hover:bg-emerald-700">W</span>
                        <span class="text-left leading-tight">
                            <span class="block text-xl font-bold tracking-tight text-slate-900">WarungOps <span class="text-emerald-600">AI</span></span>
                            <span class="block text-xs font-medium text-slate-500">Operasional UMKM Cerdas</span>
                        </span>
                    </a>

                    <div class="hidden lg:block space-y-4">
                        <div class="inline-flex items-center gap-1.5 rounded-full bg-emerald-100 px-3 py-1 text-[11px] font-bold text-emerald-800">
                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-600"></span>
                            POS Multi-Booth · Gudang · Gemini AI
                        </div>

                        <h2 class="text-2xl font-bold tracking-tight text-slate-900 leading-snug">
                            @yield('aside_heading', 'Kendalikan omzet, stok gudang, dan profit setiap booth dalam satu layar.')
                        </h2>
                        <p class="text-sm leading-relaxed text-slate-500">
                            @yield('aside_subtitle', 'Dirancang khusus untuk pemilik usaha F&B dan retail multi-cabang dengan perhitungan HPP deterministik dan analisis AI harian.')
                        </p>

                        <div class="grid grid-cols-1 gap-2.5 pt-1">
                            <div class="flex items-start gap-3 rounded-2xl border border-slate-200/80 bg-white/90 p-3.5 shadow-2xs">
                                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700 text-sm font-bold">📊</span>
                                <div class="min-w-0">
                                    <div class="text-xs font-bold text-slate-900">Rekap Profit & HPP Real-Time</div>
                                    <div class="text-[11px] text-slate-500">Pantau laba bersih harian, biaya booth, hingga selisih stok opname.</div>
                                </div>
                            </div>
                            <div class="flex items-start gap-3 rounded-2xl border border-slate-200/80 bg-white/90 p-3.5 shadow-2xs">
                                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-amber-50 text-amber-700 text-sm font-bold">✨</span>
                                <div class="min-w-0">
                                    <div class="text-xs font-bold text-slate-900">Copilot & Rekomendasi Par Level AI</div>
                                    <div class="text-[11px] text-slate-500">Tanya performa toko dan hitung stok ideal berbasis riwayat penjualan.</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Right Auth Card --}}
                <div class="lg:col-span-7">
                    <div class="mx-auto w-full @yield('card_width', 'max-w-md lg:max-w-lg') rounded-2xl border border-slate-200/90 bg-white p-5 sm:p-7 lg:p-8 shadow-sm">
                        @yield('content')
                    </div>

                    <div class="mt-4 text-center text-xs text-slate-500">
                        @yield('footer_links')
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
