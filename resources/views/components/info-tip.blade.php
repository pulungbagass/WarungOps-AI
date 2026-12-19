@props(['label' => 'Info'])
{{-- Tooltip (i) kontekstual: tampil saat hover / fokus / ketuk. Gunakan hanya pada kolom yang butuh penjelasan. --}}
<span class="wo-tip align-middle" x-data="{ tip: false }" @mouseenter="tip = true" @mouseleave="tip = false" @keydown.escape.stop="tip = false" @click.outside="tip = false">
    <button type="button" data-compact @click.prevent="tip = !tip" @focus="tip = true" @blur="tip = false"
            class="ml-1 inline-flex h-4 w-4 items-center justify-center rounded-full border border-slate-300 bg-white text-[10px] font-bold italic leading-none text-slate-500 transition hover:border-emerald-500 hover:text-emerald-600 !min-h-0"
            aria-label="{{ $label }}">i</button>
    <span x-show="tip" x-cloak role="tooltip" class="wo-tip-box"
          x-transition:enter="transition ease-out duration-150" x-transition:enter-start="opacity-0 translate-y-1" x-transition:enter-end="opacity-100 translate-y-0"
          x-transition:leave="transition ease-in duration-100" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0">{{ $slot }}</span>
</span>
