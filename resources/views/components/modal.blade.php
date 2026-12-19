@props([
    'show',
    'panel' => 'w-full max-w-lg rounded-2xl bg-white p-4 shadow-2xl sm:p-6',
    'label' => 'Dialog',
])
{{-- Modal standar WarungOps: di-teleport ke <body> agar backdrop SELALU menutup 100% viewport (atas–bawah),
     tidak terpengaruh transform/opacity pada konten halaman. Animasi: backdrop fade + panel scale/translate. --}}
<template x-teleport="body">
    <div class="wo-modal no-print" role="dialog" aria-modal="true" aria-label="{{ $label }}"
         :class="{{ $show }} ? '' : 'pointer-events-none'"
         x-effect="document.body.classList.toggle('overflow-hidden', {{ $show }})"
         @keydown.escape.window="{{ $show }} = false">
        <div x-show="{{ $show }}" x-cloak class="wo-backdrop bg-slate-900/50 backdrop-blur-xs"
             x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
             x-transition:leave="transition ease-in duration-150" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"></div>
        <div x-show="{{ $show }}" x-cloak class="wo-scroll" @click.self="{{ $show }} = false">
            <div class="wo-center" @click.self="{{ $show }} = false">
                <div x-show="{{ $show }}" x-cloak
                     x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 scale-95 translate-y-3" x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                     x-transition:leave="transition ease-in duration-150" x-transition:leave-start="opacity-100 scale-100 translate-y-0" x-transition:leave-end="opacity-0 scale-95 translate-y-2"
                     {{ $attributes->merge(['class' => 'relative '.$panel.' max-h-[92dvh] overflow-y-auto overscroll-contain']) }}>
                    {{ $slot }}
                </div>
            </div>
        </div>
    </div>
</template>
