<!DOCTYPE html>
<html lang="id" class="h-full bg-slate-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#059669">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="wo-user" content="{{ auth()->id() }}">
    <meta name="wo-role" content="{{ auth()->user()?->isOwner() ? 'owner' : (auth()->check() ? 'cashier' : 'guest') }}">
    <link rel="icon" type="image/x-icon" href="{{ asset('restorant.ico') }}?v=2">
    <title>@yield('title', 'WarungOps AI') — Operasional UMKM Cerdas</title>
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
@php
    $currentUser = auth()->user();
    $isOwner = (bool) $currentUser?->isOwner();
    $activeBooth = $booth ?? null;

    // Booth yang dapat diakses (switcher mobile & Copilot): owner = semua booth aktif miliknya, kasir = booth penugasan
    $switcherBooths = collect();
    if ($currentUser) {
        $boothQuery = $isOwner
            ? \App\Models\Booth::where('owner_id', $currentUser->id)
            : $currentUser->assignedBooths();
        $switcherBooths = $boothQuery->where('booths.is_active', true)->orderBy('booths.code')->get();
    }

    $boothRouteName = in_array(request()->route()?->getName(), ['booth.pos', 'booth.inventory', 'booth.expenses'], true)
        ? request()->route()->getName() : 'booth.pos';

    $icons = [
        'home' => 'M2.25 12l8.954-8.955a1.126 1.126 0 011.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25',
        'cube' => 'M21 7.5l-9-5.25L3 7.5m18 0l-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9',
        'book' => 'M12 6.042A8.967 8.967 0 006 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 016 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 016-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0018 18a8.967 8.967 0 00-6 2.292m0-14.25v14.25',
        'users' => 'M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z',
        'note' => 'M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z',
        'calendar' => 'M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5',
        'pos' => 'M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5z',
        'stock' => 'M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z',
        'cash' => 'M2.25 18.75a60.07 60.07 0 0115.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 013 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 00-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 01-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 003 15h-.75M15 10.5a3 3 0 11-6 0 3 3 0 016 0zm3 0h.008v.008H18V10.5zm-12 0h.008v.008H6V10.5z',
        'swap' => 'M7.5 21L3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5',
        'search' => 'M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z',
        'logout' => 'M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15m3 0l3-3m0 0l-3-3m3 3H9',
        'back' => 'M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18',
        'chevron' => 'M19.5 8.25l-7.5 7.5-7.5-7.5',
        'chevron_left' => 'M15.75 19.5L8.25 12l7.5-7.5',
        'menu' => 'M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5',
        'opname' => 'M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25z',
        'sparkles' => 'M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09zM18.259 8.715L18 9.75l-.259-1.035a3.375 3.375 0 00-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 002.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 002.456 2.456L21.75 6l-1.035.259a3.375 3.375 0 00-2.456 2.456zM16.894 20.567L16.5 21.75l-.394-1.183a2.25 2.25 0 00-1.423-1.423L13.5 18.75l1.183-.394a2.25 2.25 0 001.423-1.423l.394-1.183.394 1.183a2.25 2.25 0 001.423 1.423l1.183.394-1.183.394a2.25 2.25 0 00-1.423 1.423z',
        'close' => 'M6 18L18 6M6 6l12 12',
    ];
    $svg = fn (string $name, string $cls = 'h-[18px] w-[18px]') => '<svg class="'.$cls.' shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="'.$icons[$name].'"/></svg>';

    // Navigasi utama owner
    $ownerNav = $isOwner ? [
        ['href' => route('owner.dashboard'), 'match' => ['owner.dashboard'], 'full' => 'Dashboard', 'icon' => 'home'],
        ['href' => route('owner.calendar.index'), 'match' => ['owner.calendar.*'], 'full' => 'Kalender Ops', 'icon' => 'calendar'],
        ['href' => route('owner.par_levels.index'), 'match' => ['owner.par_levels.*'], 'full' => 'AI Par Level Stok', 'icon' => 'sparkles'],
        ['href' => route('owner.warehouse.index'), 'match' => ['owner.warehouse.*'], 'full' => 'Gudang Utama', 'icon' => 'cube'],
        ['href' => route('owner.menus.index'), 'match' => ['owner.menus.*'], 'full' => 'Menu & Resep', 'icon' => 'book'],
        ['href' => route('owner.booths.index'), 'match' => ['owner.booths.*'], 'full' => 'Booth & Kasir', 'icon' => 'users'],
        ['href' => route('owner.notes.index'), 'match' => ['owner.notes.*'], 'full' => 'Catatan Ops', 'icon' => 'note'],
    ] : ($currentUser ? [
        ['href' => route('cashier.dashboard'), 'match' => ['cashier.dashboard'], 'full' => 'Dashboard Kasir', 'icon' => 'home'],
    ] : []);

    // Booth target untuk grup Operasional (booth aktif atau booth pertama yang tersedia)
    $opsBooth = $activeBooth ?? $switcherBooths->first();
    $isOpnameTab = request()->routeIs('booth.inventory') && request('tab') === 'opname';

    // Navigasi operasional booth (Kasir POS, Stok & Restock, Stok Opname, Rekap / Biaya)
    $boothNav = $opsBooth ? [
        ['href' => route('booth.pos', $opsBooth), 'on' => request()->routeIs('booth.pos'), 'full' => 'Kasir POS', 'icon' => 'pos'],
        ['href' => route('booth.inventory', $opsBooth), 'on' => request()->routeIs('booth.inventory') && !$isOpnameTab, 'full' => 'Stok & Restock', 'icon' => 'stock'],
        ['href' => route('booth.inventory', ['booth' => $opsBooth, 'tab' => 'opname']), 'on' => $isOpnameTab, 'full' => 'Stok Opname', 'icon' => 'opname'],
        ['href' => route('booth.expenses', $opsBooth), 'on' => request()->routeIs('booth.expenses'), 'full' => 'Rekap / Biaya', 'icon' => 'cash'],
    ] : [];

    $roleLabel = $isOwner ? 'Owner' : 'Kasir';
    $badgeText = $activeBooth ? $activeBooth->code : $roleLabel;
@endphp
<body class="min-h-full font-sans text-slate-800 antialiased"
      data-spa="{{ $currentUser ? '1' : '0' }}"
      data-page="@yield('page_key', 'default')"
      x-data="globalSearchPalette()"
      x-effect="document.body.classList.toggle('overflow-hidden', $store.ui.navOpen && window.innerWidth < 1024)"
      @keydown.escape.window="$store.ui.navOpen = false"
      @keydown.window="handleShortcut($event)">

    <div class="flex min-h-screen min-h-dvh flex-col lg:flex-row">
        {{-- ═════════ Side Navbar Collapsible (swap-region SPA) ═════════ --}}
        @if($currentUser)
            {{-- Backdrop drawer (< lg) --}}
            <div class="no-print fixed inset-0 z-40 bg-slate-900/50 backdrop-blur-xs transition-opacity duration-200 lg:hidden"
                 :class="$store.ui.navOpen ? 'opacity-100 visible' : 'opacity-0 invisible pointer-events-none'"
                 @click="$store.ui.navOpen = false" aria-hidden="true"></div>

            {{-- Sidebar: off-canvas (< lg) · sticky collapsible rail/full (lg+) --}}
            <aside id="spa-navbar" data-spa-region data-nav-sig="{{ auth()->id() }}-{{ $activeBooth->id ?? 0 }}"
                   aria-label="Menu navigasi utama"
                   class="no-print fixed inset-y-0 left-0 z-50 flex w-[82vw] max-w-[288px] flex-col border-r border-slate-200/80 bg-white shadow-2xl will-change-transform transition-transform duration-250 ease-out lg:sticky lg:top-0 lg:z-30 lg:h-screen lg:h-dvh lg:shrink-0 lg:translate-x-0 lg:shadow-none lg:transition-[width] lg:duration-200"
                   :class="[
                       $store.ui.navOpen ? 'translate-x-0 pointer-events-auto' : '-translate-x-full pointer-events-none lg:pointer-events-auto',
                       $store.ui.sidebarCollapsed ? 'lg:w-[76px]' : 'lg:w-64'
                   ]">
                {{-- Header Sidebar: Brand & Collapse/Close --}}
                <div class="flex h-14 shrink-0 items-center justify-between border-b border-slate-100 px-3 sm:h-16 lg:px-3.5 pt-[env(safe-area-inset-top)] lg:pt-0">
                    <a href="{{ $isOwner ? route('owner.dashboard') : route('cashier.dashboard') }}"
                       class="group flex min-w-0 items-center gap-2.5"
                       :class="$store.ui.sidebarCollapsed ? 'lg:mx-auto' : ''">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-emerald-600 font-bold text-white shadow-xs transition group-hover:bg-emerald-700">W</span>
                        <span class="min-w-0 leading-tight" :class="$store.ui.sidebarCollapsed ? 'lg:hidden' : ''">
                            <span class="block truncate text-sm font-bold tracking-tight text-slate-900">WarungOps <span class="text-emerald-600">AI</span></span>
                            <span class="block truncate text-[11px] font-medium text-slate-500">
                                {{ $activeBooth ? $activeBooth->name : ($isOwner ? 'Konsol Pemilik' : 'Portal Kasir') }}
                            </span>
                        </span>
                    </a>

                    {{-- Tombol tutup drawer (< lg) --}}
                    <button type="button" @click="$store.ui.navOpen = false" aria-label="Tutup menu" data-compact
                            class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl text-slate-500 hover:bg-slate-100 lg:hidden">
                        {!! $svg('close', 'h-5 w-5') !!}
                    </button>

                    {{-- Tombol collapse/expand rail (lg+) --}}
                    <button type="button" @click="$store.ui.toggleSidebar()"
                            :aria-label="$store.ui.sidebarCollapsed ? 'Perluas sidebar' : 'Perkecil sidebar'"
                            :title="$store.ui.sidebarCollapsed ? 'Perluas sidebar' : 'Perkecil sidebar'"
                            data-compact
                            class="hidden h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-slate-200 text-slate-500 transition hover:bg-slate-100 hover:text-slate-800 lg:flex"
                            :class="$store.ui.sidebarCollapsed ? 'lg:hidden' : ''">
                        {!! $svg('chevron_left', 'h-4 w-4') !!}
                    </button>
                </div>

                {{-- Tombol expand saat mode icon rail (lg+) --}}
                <div x-show="$store.ui.sidebarCollapsed" x-cloak class="hidden justify-center border-b border-slate-100 py-2 lg:flex">
                    <button type="button" @click="$store.ui.toggleSidebar()" aria-label="Perluas sidebar" title="Perluas sidebar" data-compact
                            class="flex h-9 w-11 items-center justify-center rounded-xl text-slate-500 transition hover:bg-slate-100 hover:text-slate-800">
                        <span class="rotate-180 inline-flex">{!! $svg('chevron_left', 'h-4 w-4') !!}</span>
                    </button>
                </div>

                {{-- Daftar Navigasi --}}
                <nav class="flex-1 space-y-4 overflow-y-auto overscroll-contain px-2.5 py-3.5 scrollbar-none" aria-label="Navigasi sidebar">
                    @if(count($ownerNav))
                        <div class="space-y-1">
                            <div class="px-2.5 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400"
                                 :class="$store.ui.sidebarCollapsed ? 'lg:hidden' : ''">
                                {{ $isOwner ? 'Konsol Owner' : 'Area Kasir' }}
                            </div>
                            @foreach($ownerNav as $item)
                                @php $on = request()->routeIs(...$item['match']); @endphp
                                <a href="{{ $item['href'] }}" data-nav-link data-nav-kind="top"
                                   @if($on) aria-current="page" @endif
                                   title="{{ $item['full'] }}"
                                   class="group flex min-h-[44px] items-center gap-3 rounded-xl px-3 text-[13px] sm:text-sm font-semibold text-slate-600 transition hover:bg-slate-100 hover:text-slate-900"
                                   :class="$store.ui.sidebarCollapsed ? 'lg:justify-center lg:px-0' : ''">
                                    {!! $svg($item['icon'], 'h-[19px] w-[19px]') !!}
                                    <span class="min-w-0 flex-1 truncate" :class="$store.ui.sidebarCollapsed ? 'lg:hidden' : ''">{{ $item['full'] }}</span>
                                </a>
                            @endforeach
                        </div>
                    @endif

                    {{-- Grup Accordion: Operasional (Kasir POS, Stok & Restock, Stok Opname, Rekap / Biaya) --}}
                    <div class="space-y-1">
                        <button type="button"
                                @click="$store.ui.toggleGroup('operasional')"
                                :aria-expanded="$store.ui.groups.operasional"
                                title="Operasional Booth"
                                class="flex min-h-[44px] w-full items-center gap-3 rounded-xl px-3 text-left text-[13px] sm:text-sm font-bold text-slate-700 transition hover:bg-slate-100"
                                :class="$store.ui.sidebarCollapsed ? 'lg:justify-center lg:px-0' : ''">
                            <span class="text-amber-600">{!! $svg('pos', 'h-[19px] w-[19px]') !!}</span>
                            <span class="min-w-0 flex-1 truncate" :class="$store.ui.sidebarCollapsed ? 'lg:hidden' : ''">Operasional</span>
                            <span class="text-slate-400 transition-transform duration-200"
                                  :class="[
                                      $store.ui.groups.operasional ? 'rotate-180' : '',
                                      $store.ui.sidebarCollapsed ? 'lg:hidden' : ''
                                  ]">{!! $svg('chevron', 'h-3.5 w-3.5') !!}</span>
                        </button>

                        <div class="grid transition-[grid-template-rows,opacity] duration-200 ease-out"
                             :class="[
                                 $store.ui.groups.operasional ? 'grid-rows-[1fr] opacity-100' : 'grid-rows-[0fr] opacity-0',
                                 $store.ui.sidebarCollapsed ? 'lg:grid-rows-[1fr] lg:opacity-100' : ''
                             ]">
                            <div class="min-h-0 overflow-hidden">
                                <div class="space-y-1 pt-0.5 ml-3 border-l-2 border-slate-100 pl-2.5"
                                     :class="$store.ui.sidebarCollapsed ? 'lg:ml-0 lg:border-l-0 lg:pl-0' : ''">
                                    @if($opsBooth)
                                        @if(!$activeBooth && $switcherBooths->count() > 1)
                                            <div class="px-2 py-1 text-[10px] font-bold uppercase tracking-wider text-amber-700"
                                                 :class="$store.ui.sidebarCollapsed ? 'lg:hidden' : ''">
                                                {{ $opsBooth->code }} · {{ $opsBooth->name }}
                                            </div>
                                        @endif
                                        @foreach($boothNav as $item)
                                            <a href="{{ $item['href'] }}" data-nav-link data-nav-kind="sub"
                                               @if($item['on']) aria-current="page" @endif
                                               title="{{ $item['full'] }}"
                                               class="flex min-h-[44px] items-center gap-3 rounded-xl px-2.5 text-[13px] font-semibold text-slate-600 transition hover:bg-slate-100 hover:text-slate-900"
                                               :class="$store.ui.sidebarCollapsed ? 'lg:justify-center lg:px-0' : ''">
                                                {!! $svg($item['icon'], 'h-[18px] w-[18px]') !!}
                                                <span class="min-w-0 flex-1 truncate" :class="$store.ui.sidebarCollapsed ? 'lg:hidden' : ''">{{ $item['full'] }}</span>
                                            </a>
                                        @endforeach
                                    @endif

                                    <a href="{{ route('booth.selector') }}" data-nav-link data-nav-kind="sub"
                                       @if(request()->routeIs('booth.selector')) aria-current="page" @endif
                                       title="{{ $activeBooth ? 'Ganti Booth' : 'Pilih Booth POS' }}"
                                       class="flex min-h-[44px] items-center gap-3 rounded-xl px-2.5 text-[13px] font-semibold text-amber-700 transition hover:bg-amber-50"
                                       :class="$store.ui.sidebarCollapsed ? 'lg:justify-center lg:px-0' : ''">
                                        {!! $svg('swap', 'h-[18px] w-[18px]') !!}
                                        <span class="min-w-0 flex-1 truncate" :class="$store.ui.sidebarCollapsed ? 'lg:hidden' : ''">{{ $activeBooth ? 'Ganti Booth' : 'Pilih Booth' }}</span>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Pindah Booth Cepat (jika lebih dari 1 booth) --}}
                    @if($switcherBooths->count() > 1)
                        <div class="space-y-1 pt-1" :class="$store.ui.sidebarCollapsed ? 'lg:hidden' : ''">
                            <div class="px-2.5 pb-0.5 text-[10px] font-bold uppercase tracking-wider text-slate-400">Daftar Booth Aktif</div>
                            @foreach($switcherBooths as $sb)
                                @php $isCurrent = $activeBooth && (int) $activeBooth->id === (int) $sb->id; @endphp
                                <a href="{{ route($boothRouteName, $sb) }}"
                                   class="flex min-h-[44px] items-center gap-2.5 rounded-xl px-3 text-xs font-semibold transition {{ $isCurrent ? 'bg-amber-50 text-amber-900 ring-1 ring-amber-200' : 'text-slate-600 hover:bg-slate-100' }}">
                                    <span class="shrink-0 rounded-md px-1.5 py-0.5 text-[10px] font-bold {{ $isCurrent ? 'bg-amber-600 text-white' : 'bg-slate-100 text-slate-600' }}">{{ $sb->code }}</span>
                                    <span class="min-w-0 flex-1 truncate">{{ $sb->name }}</span>
                                </a>
                            @endforeach
                        </div>
                    @endif

                    {{-- Aksi cepat Pencarian AI di drawer mobile/tablet --}}
                    <div class="pt-1 lg:hidden">
                        <button type="button" @click="$store.ui.navOpen = false; openSearch()"
                                class="flex min-h-[44px] w-full items-center gap-3 rounded-xl border border-slate-200 bg-slate-50/70 px-3 text-[13px] font-semibold text-slate-700 transition hover:bg-slate-100">
                            <span class="text-emerald-600">{!! $svg('search', 'h-[18px] w-[18px]') !!}</span>
                            <span>Pencarian AI Cepat</span>
                        </button>
                    </div>
                </nav>

                {{-- Footer Sidebar: Toggle Tema, Profil & Keluar --}}
                <div class="shrink-0 space-y-2 border-t border-slate-100 p-2.5 pb-safe">
                    <button type="button" @click="$store.theme.toggle()"
                            :aria-label="$store.theme.isDark ? 'Ganti ke mode terang' : 'Ganti ke mode gelap'"
                            :title="$store.theme.isDark ? 'Mode Terang' : 'Mode Gelap'"
                            class="flex min-h-[38px] w-full items-center gap-2.5 rounded-xl border border-slate-200 bg-slate-50 px-3 text-xs font-semibold text-slate-600 transition hover:bg-slate-100 hover:text-slate-900"
                            :class="$store.ui.sidebarCollapsed ? 'lg:justify-center lg:px-0' : ''">
                        {{-- Sun icon (shown when dark) --}}
                        <svg x-show="$store.theme.isDark" x-cloak class="h-[17px] w-[17px] shrink-0 text-amber-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/>
                        </svg>
                        {{-- Moon icon (shown when light) --}}
                        <svg x-show="!$store.theme.isDark" class="h-[17px] w-[17px] shrink-0 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>
                        </svg>
                        <span class="min-w-0 flex-1 truncate text-left" :class="$store.ui.sidebarCollapsed ? 'lg:hidden' : ''" x-text="$store.theme.isDark ? 'Mode Gelap' : 'Mode Terang'"></span>
                        <span class="h-4 w-7 rounded-full p-0.5 transition-colors" :class="[$store.theme.isDark ? 'bg-emerald-600' : 'bg-slate-300', $store.ui.sidebarCollapsed ? 'lg:hidden' : '']">
                            <span class="block h-3 w-3 rounded-full bg-white shadow-xs transition-transform" :class="$store.theme.isDark ? 'translate-x-3' : 'translate-x-0'"></span>
                        </span>
                    </button>

                    <div class="flex items-center gap-2.5 rounded-xl bg-slate-50 p-2" :class="$store.ui.sidebarCollapsed ? 'lg:justify-center lg:bg-transparent lg:p-1' : ''">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-slate-900 text-xs font-bold text-white" title="{{ $currentUser->name }} ({{ $roleLabel }})">
                            {{ mb_strtoupper(mb_substr($currentUser->name, 0, 1)) }}
                        </span>
                        <div class="min-w-0 flex-1" :class="$store.ui.sidebarCollapsed ? 'lg:hidden' : ''">
                            <div class="truncate text-xs font-semibold text-slate-900">{{ $currentUser->name }}</div>
                            <div class="text-[10px] font-bold uppercase tracking-wider {{ $isOwner ? 'text-emerald-600' : 'text-amber-600' }}">{{ $roleLabel }}</div>
                        </div>
                        <form method="POST" action="{{ route('logout') }}" data-no-spa :class="$store.ui.sidebarCollapsed ? 'lg:hidden' : ''">
                            @csrf
                            <button type="submit" title="Keluar" aria-label="Keluar" data-compact
                                    class="flex h-9 w-9 items-center justify-center rounded-lg text-rose-600 transition hover:bg-rose-100">
                                {!! $svg('logout', 'h-4 w-4') !!}
                            </button>
                        </form>
                    </div>
                    <form method="POST" action="{{ route('logout') }}" data-no-spa x-show="$store.ui.sidebarCollapsed" x-cloak class="mt-1 hidden lg:block">
                        @csrf
                        <button type="submit" title="Keluar" aria-label="Keluar" data-compact
                                class="flex h-10 w-full items-center justify-center rounded-xl text-rose-600 transition hover:bg-rose-50">
                            {!! $svg('logout', 'h-4 w-4') !!}
                        </button>
                    </form>
                </div>
            </aside>
        @endif

        {{-- ═════════ Kolom Kanan: Topbar Minimal + Konten Utama ═════════ --}}
        <div class="flex min-w-0 flex-1 flex-col">
            <header id="spa-topbar" data-spa-region class="no-print sticky top-0 z-30 border-b border-slate-200/80 bg-white/95 backdrop-blur-md pt-[env(safe-area-inset-top)]">
                <div class="mx-auto flex h-14 max-w-7xl items-center justify-between gap-2 px-3 sm:px-6 lg:px-8">
                    <div class="flex min-w-0 flex-1 items-center gap-2">
                        @if($currentUser)
                            {{-- Satu tombol toggle minimal untuk Tablet & Mobile (< lg) --}}
                            <button type="button" @click="$store.ui.navOpen = !$store.ui.navOpen"
                                    class="-ml-1 flex h-11 w-11 shrink-0 items-center justify-center rounded-xl text-slate-700 transition hover:bg-slate-100 active:scale-95 lg:hidden"
                                    aria-label="Buka menu navigasi" :aria-expanded="$store.ui.navOpen">
                                {!! $svg('menu', 'h-5 w-5') !!}
                            </button>
                        @endif

                        {{-- Identitas konteks aktif (ringkas, tanpa menumpuk link) --}}
                        <div class="flex min-w-0 items-center gap-2">
                            @if($activeBooth)
                                <span class="shrink-0 rounded-lg bg-slate-900 px-2 py-1 text-[10px] font-bold tracking-wide text-white sm:text-[11px]">{{ $activeBooth->code }}</span>
                                <span class="truncate text-xs font-bold text-slate-800 sm:text-sm">{{ $activeBooth->name }}</span>
                            @else
                                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-emerald-600 text-xs font-bold text-white lg:hidden">W</span>
                                <span class="truncate text-sm font-bold tracking-tight text-slate-900 lg:hidden">WarungOps <span class="text-emerald-600">AI</span></span>
                                <span class="hidden lg:inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-bold uppercase tracking-wider {{ $isOwner ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-800' }}">{{ $roleLabel }}</span>
                            @endif
                        </div>
                    </div>

                    <div class="flex shrink-0 items-center gap-1.5 sm:gap-2">
                        @if($currentUser)
                            <button type="button" @click="openSearch()" aria-label="Cari (Ctrl+K)"
                                    class="inline-flex h-11 w-11 items-center justify-center rounded-xl border border-slate-200 bg-slate-50 text-slate-600 transition hover:border-slate-300 hover:bg-slate-100 active:scale-95 sm:h-10 sm:w-auto sm:gap-2 sm:px-3 sm:text-xs sm:font-medium">
                                <span class="text-emerald-600">{!! $svg('search', 'h-[18px] w-[18px]') !!}</span>
                                <span class="hidden sm:inline">Cari AI…</span>
                                <kbd class="hidden md:inline-block rounded border border-slate-200 bg-white px-1.5 py-0.5 text-[10px] font-semibold text-slate-500">⌘K</kbd>
                            </button>
                        @endif

                        <div id="spa-header-actions" class="contents">@yield('header_actions')</div>
                    </div>
                </div>
            </header>

            {{-- ═════════ Konten utama (swap-region SPA) ═════════ --}}
            <main id="spa-main-content" data-spa-region tabindex="-1"
                  data-page="@yield('page_key', 'default')"
                  data-booth-id="{{ $activeBooth->id ?? ($selectedBoothId ?? '') }}"
                  class="mx-auto w-full max-w-7xl flex-1 px-3 pt-4 outline-none sm:px-6 sm:pt-5 lg:px-8 {{ $isOwner ? 'pb-24' : 'pb-8' }}">
                {{-- Flash server → Smooth Toast (dikonsumsi oleh ui-kit.js; tidak ada alert statis) --}}
                @foreach(['success', 'warning', 'info', 'error'] as $flashType)
                    @if(session($flashType))
                        <div data-flash="{{ $flashType }}" data-flash-message="{{ session($flashType) }}" hidden></div>
                    @endif
                @endforeach
                @if($errors->any())
                    <div data-flash="error" data-flash-list="1" data-flash-message="{{ implode("\n", $errors->all()) }}" hidden></div>
                @endif

                @yield('content')

                {{-- Script halaman: dijalankan ulang oleh router SPA di setiap navigasi --}}
                @stack('scripts')
            </main>
        </div>
    </div>

    {{-- ═════════ Copilot AI persisten — di LUAR region SPA, state di Alpine.store('aiCopilot') ═════════ --}}
    @if($isOwner)
        <div id="persistent-ai-copilot" data-turbo-permanent data-chat-url="{{ route('owner.ai.copilot.chat') }}" class="no-print" x-data>
            <button type="button" @click="$store.aiCopilot.open()" x-show="!$store.aiCopilot.isOpen" data-compact
                    class="copilot-fab fixed right-3 z-40 inline-flex min-h-[42px] items-center gap-1.5 rounded-full bg-emerald-600 px-3.5 text-xs font-bold text-white shadow-lg shadow-emerald-900/20 transition hover:bg-emerald-700 active:scale-95 sm:right-5 sm:min-h-[48px] sm:gap-2 sm:px-4 sm:text-sm"
                    aria-label="Buka Tanya Asisten AI">
                <span aria-hidden="true">✨</span><span class="hidden sm:inline">Tanya Asisten AI</span><span class="sm:hidden">Asisten AI</span>
            </button>

            <div x-show="$store.aiCopilot.isOpen" x-cloak
                 x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 translate-y-6" x-transition:enter-end="opacity-100 translate-y-0"
                 x-transition:leave="transition ease-in duration-150" x-transition:leave-start="opacity-100 translate-y-0" x-transition:leave-end="opacity-0 translate-y-6"
                 class="fixed inset-x-0 bottom-0 z-[60] flex h-[88dvh] w-full flex-col rounded-t-3xl border border-slate-200 bg-white shadow-2xl sm:inset-x-auto sm:bottom-5 sm:right-5 sm:h-[36rem] sm:max-h-[calc(100dvh-2.5rem)] sm:w-[25rem] sm:rounded-2xl"
                 role="dialog" aria-label="Asisten AI WarungOps">
                <div class="flex shrink-0 items-center justify-between rounded-t-3xl bg-slate-900 px-4 py-3 text-white sm:rounded-t-2xl">
                    <div>
                        <div class="text-sm font-bold">Asisten AI WarungOps</div>
                        <div class="text-[11px] text-slate-300">Jawaban dari data live toko Anda</div>
                    </div>
                    <div class="flex items-center gap-1">
                        <button type="button" @click="$store.aiCopilot.reset()" class="min-h-[40px] rounded-lg px-2.5 text-xs font-semibold text-slate-300 hover:bg-slate-800">Baru</button>
                        <button type="button" @click="$store.aiCopilot.close()" aria-label="Tutup" class="flex h-10 w-10 items-center justify-center rounded-lg text-xl leading-none text-slate-300 hover:bg-slate-800">×</button>
                    </div>
                </div>

                @if($switcherBooths->count() > 0)
                    <div class="flex shrink-0 items-center gap-2 border-b border-slate-100 bg-slate-50 px-3 py-2">
                        <label for="copilot-booth" class="shrink-0 text-[11px] font-bold uppercase tracking-wide text-slate-500">Fokus</label>
                        <select id="copilot-booth" :value="$store.aiCopilot.selectedBoothId" @change="$store.aiCopilot.pickBooth($event.target.value)"
                                class="min-h-[40px] w-full rounded-lg border border-slate-200 bg-white px-2 text-xs font-semibold text-slate-700 focus:border-emerald-500 focus:outline-none">
                            <option value="">Semua booth</option>
                            @foreach($switcherBooths as $sb)
                                <option value="{{ $sb->id }}">{{ $sb->code }} · {{ $sb->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif

                <div id="copilot-scroller" class="flex-1 space-y-3 overflow-y-auto overscroll-contain px-4 py-3 text-sm">
                    <div x-show="$store.aiCopilot.messages.length === 0" class="space-y-2">
                        <p class="text-xs text-slate-500">Halo! Tanyakan apa saja tentang omzet, laba, stok, menu, dan biaya. Percakapan tetap tersimpan saat Anda berpindah halaman.</p>
                        <template x-for="p in $store.aiCopilot.starters" :key="p">
                            <button type="button" @click="$store.aiCopilot.ask(p)"
                                    class="block min-h-[44px] w-full rounded-xl border border-emerald-200 bg-emerald-50/60 px-3 py-2 text-left text-xs font-semibold text-emerald-800 transition hover:bg-emerald-100 active:scale-[.99]" x-text="p"></button>
                        </template>
                    </div>

                    <template x-for="(m, i) in $store.aiCopilot.messages" :key="i">
                        <div class="min-w-0" :class="m.role === 'user' ? 'flex justify-end' : 'flex justify-start'">
                            <div x-show="m.role === 'user'" class="max-w-[85%] whitespace-pre-wrap break-words [overflow-wrap:anywhere] rounded-2xl rounded-br-md bg-emerald-600 px-3 py-2 text-white" x-text="m.content"></div>
                            <div x-show="m.role === 'assistant'" class="prose-ai min-w-0 max-w-[94%] break-words [overflow-wrap:anywhere] rounded-2xl rounded-bl-md border px-3 py-2"
                                 :class="m.error ? 'border-amber-200 bg-amber-50' : 'border-slate-200 bg-slate-50'" x-html="m.html"></div>
                        </div>
                    </template>

                    <div x-show="$store.aiCopilot.loading" class="flex items-center gap-2 text-xs text-slate-500">
                        <span class="inline-flex gap-1"><span class="h-1.5 w-1.5 animate-bounce rounded-full bg-emerald-500"></span><span class="h-1.5 w-1.5 animate-bounce rounded-full bg-emerald-500 [animation-delay:120ms]"></span><span class="h-1.5 w-1.5 animate-bounce rounded-full bg-emerald-500 [animation-delay:240ms]"></span></span>
                        <span x-text="$store.aiCopilot.statusLabel"></span>
                    </div>
                    <div x-show="$store.aiCopilot.typingMsgIndex !== null" x-cloak class="flex justify-end">
                        <button type="button" @click="$store.aiCopilot.skipTyping()"
                                class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-600 shadow-2xs transition hover:bg-slate-50 hover:text-slate-900">
                            Tampilkan Langsung
                        </button>
                    </div>
                </div>

                <form @submit.prevent="$store.aiCopilot.ask()" class="flex shrink-0 items-end gap-2 border-t border-slate-100 p-3 pb-safe">
                    <textarea x-model="$store.aiCopilot.input" rows="1" maxlength="1000" placeholder="Tulis pertanyaan…" enterkeyhint="send"
                              @keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); $store.aiCopilot.ask(); }"
                              class="max-h-28 min-h-[44px] flex-1 resize-none rounded-xl border border-slate-200 px-3 py-2.5 text-base focus:border-emerald-500 focus:outline-none sm:text-sm"></textarea>
                    <button type="submit" :disabled="$store.aiCopilot.loading || !$store.aiCopilot.input.trim()"
                            class="min-h-[44px] rounded-xl bg-emerald-600 px-4 text-sm font-bold text-white transition active:scale-95 disabled:opacity-40"
                            :data-loading="$store.aiCopilot.loading ? 'true' : null">Kirim</button>
                </form>
            </div>
        </div>
    @endif

    {{-- ═════════ Owner-Only Stacked Floating Alarm Pop-ups (NO fullscreen modal, hidden on print) ═════════ --}}
    @if($isOwner)
        <div id="owner-alarm-stack" data-turbo-permanent x-data
             class="no-print pointer-events-none fixed top-16 right-3 z-[115] flex w-[calc(100vw-1.5rem)] max-w-sm flex-col gap-2.5 sm:right-5 sm:w-96"
             aria-live="assertive" aria-atomic="false">
            <template x-for="alarm in $store.alarms.items" :key="alarm.id">
                <div x-show="true"
                     x-transition:enter="transition ease-out duration-250"
                     x-transition:enter-start="opacity-0 translate-x-6 scale-95"
                     x-transition:enter-end="opacity-100 translate-x-0 scale-100"
                     x-transition:leave="transition ease-in duration-180"
                     x-transition:leave-start="opacity-100 translate-x-0 scale-100"
                     x-transition:leave-end="opacity-0 translate-x-6 scale-95"
                     class="pointer-events-auto rounded-2xl border border-amber-300 bg-white p-4 shadow-2xl shadow-amber-900/15 ring-1 ring-amber-500/20"
                     role="alert">
                    <div class="flex items-start gap-3">
                        <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-amber-100 text-base">⏰</span>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold uppercase text-amber-800">Pengingat Ops</span>
                                <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-600" x-text="alarm.booth_code"></span>
                            </div>
                            <h4 class="mt-1.5 text-sm font-bold text-slate-900 leading-snug" x-text="alarm.title"></h4>
                            <p class="mt-1 line-clamp-2 text-xs leading-relaxed text-slate-600" x-text="alarm.content"></p>
                            <div class="mt-1 text-[10px] font-semibold text-amber-700" x-text="alarm.remind_at_label"></div>
                        </div>
                    </div>
                    <div class="mt-3 grid grid-cols-3 gap-1.5 border-t border-slate-100 pt-2.5">
                        <button type="button"
                                @click="$store.alarms.snooze(alarm.id)"
                                :disabled="!!$store.alarms.busyIds[alarm.id]"
                                class="min-h-[36px] rounded-xl border border-slate-200 bg-slate-50 px-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-100 active:scale-95 disabled:opacity-50">
                            Nanti
                        </button>
                        <button type="button"
                                @click="$store.alarms.acknowledge(alarm.id)"
                                :disabled="!!$store.alarms.busyIds[alarm.id]"
                                class="min-h-[36px] rounded-xl bg-emerald-600 px-2 text-xs font-bold text-white transition hover:bg-emerald-700 active:scale-95 disabled:opacity-50">
                            Ok
                        </button>
                        <button type="button"
                                @click="$store.alarms.view(alarm)"
                                class="min-h-[36px] rounded-xl border border-amber-200 bg-amber-50 px-2 text-xs font-bold text-amber-800 transition hover:bg-amber-100 active:scale-95">
                            Lihat
                        </button>
                    </div>
                </div>
            </template>
        </div>
    @endif

    {{-- ═════════ Smooth Toast global (success · warning · error · info) ═════════ --}}
    <div class="wo-toast-stack no-print pointer-events-none fixed inset-x-0 z-[120] flex flex-col items-center gap-2 px-3 sm:items-end sm:px-5"
         style="bottom: calc(1rem + env(safe-area-inset-bottom));" aria-live="polite" aria-atomic="false">
        <template x-for="t in $store.toast.items" :key="t.id">
            <div x-data="{ shown: false }" x-init="$nextTick(() => requestAnimationFrame(() => shown = true))"
                 :class="[shown ? 'opacity-100 translate-y-0 scale-100' : 'opacity-0 translate-y-3 scale-95', t.onClick ? 'cursor-pointer hover:bg-slate-50' : '']"
                 @mouseenter="$store.toast.pause(t)" @mouseleave="$store.toast.resume(t)"
                 @click="if (t.onClick) { t.onClick(); $store.toast.dismiss(t.id); }"
                 class="pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-2xl border bg-white p-3.5 shadow-xl shadow-slate-900/10 ring-1 ring-black/5 transition duration-200 ease-out sm:w-96"
                 :style="{ borderColor: t.type === 'success' ? '#a7f3d0' : (t.type === 'error' ? '#fecdd3' : (t.type === 'warning' ? '#fde68a' : '#bae6fd')) }"
                 role="status">
                <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-black"
                      :class="{ 'bg-emerald-100 text-emerald-700': t.type === 'success', 'bg-rose-100 text-rose-700': t.type === 'error', 'bg-amber-100 text-amber-700': t.type === 'warning', 'bg-sky-100 text-sky-700': t.type === 'info' }"
                      x-text="t.type === 'success' ? '✓' : (t.type === 'error' ? '!' : (t.type === 'warning' ? '!' : 'i'))"></span>
                <div class="min-w-0 flex-1">
                    <div x-show="t.title" class="text-xs font-bold text-slate-900" x-text="t.title"></div>
                    <div class="break-words text-[13px] font-medium leading-snug text-slate-700" x-text="t.message"></div>
                </div>
                <button type="button" @click.stop="$store.toast.dismiss(t.id)" class="-mr-1 -mt-1 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-lg leading-none text-slate-400 hover:bg-slate-100 hover:text-slate-700" data-compact aria-label="Tutup notifikasi">&times;</button>
            </div>
        </template>
    </div>

    {{-- ═════════ Dialog konfirmasi global (pengganti window.confirm) ═════════ --}}
    <div class="wo-modal no-print" role="alertdialog" aria-modal="true" :class="$store.confirm.open ? '' : 'pointer-events-none'" style="z-index: 130;"
         @keydown.escape.window="$store.confirm.open && $store.confirm.answer(false)">
        <div x-show="$store.confirm.open" x-cloak class="wo-backdrop bg-slate-900/50 backdrop-blur-xs"
             x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
             x-transition:leave="transition ease-in duration-150" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"></div>
        <div x-show="$store.confirm.open" x-cloak class="wo-scroll" @click.self="$store.confirm.answer(false)">
            <div class="wo-center" @click.self="$store.confirm.answer(false)">
                <div x-show="$store.confirm.open" x-cloak
                     x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 scale-95 translate-y-3" x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                     x-transition:leave="transition ease-in duration-150" x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95"
                     class="relative w-full max-w-sm rounded-2xl bg-white p-5 shadow-2xl">
                    <div class="flex items-start gap-3">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-lg font-black"
                              :class="$store.confirm.tone === 'danger' ? 'bg-rose-100 text-rose-600' : 'bg-emerald-100 text-emerald-700'" x-text="$store.confirm.tone === 'danger' ? '!' : '?'"></span>
                        <div class="min-w-0">
                            <h3 class="text-base font-bold text-slate-900" x-text="$store.confirm.title"></h3>
                            <p class="mt-1 text-sm leading-relaxed text-slate-600" x-text="$store.confirm.message"></p>
                        </div>
                    </div>
                    <div class="mt-5 grid grid-cols-2 gap-2">
                        <button type="button" @click="$store.confirm.answer(false)" class="min-h-[44px] rounded-xl border border-slate-200 text-sm font-semibold text-slate-700 hover:bg-slate-50" x-text="$store.confirm.cancelLabel"></button>
                        <button type="button" @click="$store.confirm.answer(true)" class="min-h-[44px] rounded-xl text-sm font-bold text-white"
                                :class="$store.confirm.tone === 'danger' ? 'bg-rose-600 hover:bg-rose-700' : 'bg-emerald-600 hover:bg-emerald-700'" x-text="$store.confirm.confirmLabel"></button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- ═════════ Command Palette pencarian semantik (Ctrl/⌘+K atau /) ═════════ --}}
    <div x-show="searchOpen" x-cloak x-transition.opacity.duration.150ms
         class="no-print fixed inset-0 z-[70] flex items-start justify-center overflow-y-auto bg-slate-900/50 p-3 pt-[max(1rem,env(safe-area-inset-top))] backdrop-blur-xs sm:p-4 sm:pt-24"
         @click.self="searchOpen = false">
        <div x-show="searchOpen"
             x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 scale-95 -translate-y-2" x-transition:enter-end="opacity-100 scale-100 translate-y-0"
             x-transition:leave="transition ease-in duration-120" x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95"
             class="w-[95vw] max-w-2xl overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
            <div class="flex items-center gap-3 border-b border-slate-200 px-4 py-2">
                <span class="text-emerald-600">{!! $svg('search', 'h-5 w-5') !!}</span>
                <input x-ref="searchInput" x-model="query" @input.debounce.300ms="runSearch()" type="search" enterkeyhint="search"
                       placeholder="Cari menu, bahan gudang, supplier, atau catatan…"
                       class="min-h-[44px] w-full border-0 bg-transparent text-base text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-0 sm:text-sm">
                <span x-show="loading" class="text-xs font-medium text-emerald-600 animate-pulse">AI…</span>
                <button type="button" @click="searchOpen = false" class="min-h-[36px] rounded-lg bg-slate-100 px-2.5 text-xs font-semibold text-slate-500 hover:bg-slate-200">ESC</button>
            </div>

            <div class="max-h-[70dvh] space-y-5 overflow-y-auto bg-slate-50/50 p-4">
                <template x-if="!query.trim()">
                    <div class="py-8 text-center text-xs text-slate-500">
                        Ketik kata kunci atau pertanyaan natural untuk mencari di <span class="font-semibold text-slate-700">Menu & HPP</span>, <span class="font-semibold text-slate-700">Bahan Gudang</span>, dan <span class="font-semibold text-slate-700">Catatan Operasional</span> menggunakan MariaDB Vector Search.
                    </div>
                </template>

                <template x-if="query.trim() && !loading && results.menus.length === 0 && results.ingredients.length === 0 && results.notes.length === 0">
                    <div class="py-8 text-center text-sm text-slate-500">Tidak ditemukan hasil yang cocok.</div>
                </template>

                <template x-if="results.menus.length > 0">
                    <div>
                        <h4 class="mb-2 text-[11px] font-bold uppercase tracking-wider text-slate-500">Menu & HPP</h4>
                        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                            <template x-for="m in results.menus" :key="'m-' + m.id">
                                <div class="rounded-xl border border-slate-200 bg-white p-3 shadow-2xs">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="min-w-0">
                                            <div class="truncate text-sm font-semibold text-slate-900" x-text="m.name"></div>
                                            <div class="text-[11px] text-slate-500" x-text="m.sku + ' · ' + m.category"></div>
                                        </div>
                                        <span class="shrink-0 rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-bold tabular-nums whitespace-nowrap text-emerald-700" x-text="formatRp(m.selling_price)"></span>
                                    </div>
                                    <div class="mt-2 flex items-center justify-between text-[11px] tabular-nums whitespace-nowrap text-slate-600">
                                        <span>HPP: <strong x-text="formatRp(m.calculated_hpp)"></strong></span>
                                        <span>Margin: <strong class="text-emerald-700" x-text="formatRp(m.margin)"></strong></span>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>

                <template x-if="results.ingredients.length > 0">
                    <div>
                        <h4 class="mb-2 text-[11px] font-bold uppercase tracking-wider text-slate-500">Stok Bahan & Barang</h4>
                        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                            <template x-for="i in results.ingredients" :key="'i-' + i.id">
                                <div class="rounded-xl border border-slate-200 bg-white p-3 shadow-2xs">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="min-w-0">
                                            <div class="truncate text-sm font-semibold text-slate-900" x-text="i.name"></div>
                                            <div class="text-[11px] text-slate-500" x-text="i.sku"></div>
                                        </div>
                                        <span class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold" :class="i.is_low_warehouse ? 'bg-rose-50 text-rose-700' : 'bg-slate-100 text-slate-700'" x-text="'Gudang: ' + i.warehouse_stock_display"></span>
                                    </div>
                                    <div class="mt-2 flex items-center justify-between text-[11px] tabular-nums whitespace-nowrap text-slate-600">
                                        <span x-text="'Modal: ' + formatRp(i.avg_cost_per_base_unit) + '/' + i.base_unit_symbol"></span>
                                        <template x-if="i.booth_stock_display !== null">
                                            <span class="font-semibold text-amber-700" x-text="'Booth: ' + i.booth_stock_display"></span>
                                        </template>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>

                <template x-if="results.notes.length > 0">
                    <div>
                        <h4 class="mb-2 text-[11px] font-bold uppercase tracking-wider text-slate-500">Catatan Operasional Owner</h4>
                        <div class="space-y-2">
                            <template x-for="n in results.notes" :key="'n-' + n.id">
                                <div class="rounded-xl border border-slate-200 bg-white p-3 shadow-2xs">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-sm font-semibold text-slate-900" x-text="n.title"></span>
                                        <span class="shrink-0 rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-semibold text-amber-700" x-text="n.booth_name"></span>
                                    </div>
                                    <p class="mt-1 text-xs leading-relaxed text-slate-600" x-text="n.content"></p>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>

    {{-- Shell script: dieksekusi sekali (di luar region SPA) --}}
    <script>
        function globalSearchPalette() {
            return {
                searchOpen: false,
                query: '',
                loading: false,
                results: { menus: [], ingredients: [], notes: [] },

                handleShortcut(e) {
                    if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
                        e.preventDefault();
                        this.openSearch();
                    } else if (e.key === '/' && !['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement.tagName) && !document.activeElement.isContentEditable) {
                        e.preventDefault();
                        this.openSearch();
                    } else if (e.key === 'Escape' && this.searchOpen) {
                        this.searchOpen = false;
                    }
                },

                openSearch() {
                    this.searchOpen = true;
                    this.$nextTick(() => this.$refs.searchInput?.focus());
                },

                async runSearch() {
                    const q = this.query.trim();
                    if (!q) {
                        this.results = { menus: [], ingredients: [], notes: [] };
                        return;
                    }
                    this.loading = true;
                    try {
                        const params = new URLSearchParams({ q });
                        // Konteks booth mengikuti halaman aktif (berubah saat navigasi SPA)
                        const boothId = document.getElementById('spa-main-content')?.dataset.boothId;
                        if (boothId) params.set('booth_id', boothId);
                        const res = await fetch(`{{ route('search.semantic') }}?${params.toString()}`, {
                            headers: { 'Accept': 'application/json' }
                        });
                        if (res.ok) {
                            this.results = await res.json();
                        }
                    } finally {
                        this.loading = false;
                    }
                },

                formatRp(val) {
                    return 'Rp' + Math.round(Number(val || 0)).toLocaleString('id-ID');
                }
            };
        }
    </script>
</body>
</html>
