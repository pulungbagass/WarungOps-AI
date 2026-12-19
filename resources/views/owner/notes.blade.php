@extends('layouts.app')
@section('title', 'Catatan Operasional AI')

@section('content')
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        {{-- Create Note Form --}}
        <div class="lg:col-span-4">
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs sticky top-20">
                <h1 class="text-xl sm:text-2xl lg:text-3xl font-bold text-slate-900">Catatan Operasional (AI Vector)</h1>
                <p class="text-xs text-slate-500 mt-0.5 mb-4">Setiap catatan otomatis diubah menjadi vektor 768-dimensi agar
                    dapat dicari via <kbd class="rounded bg-slate-100 px-1 font-semibold">⌘K</kbd>.</p>

                <form method="POST" action="{{ route('owner.notes.store') }}" class="space-y-3 text-sm">
                    @csrf
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Judul Catatan</label>
                        <input type="text" name="title" required placeholder="Contoh: Kontak Supplier Gas & Es"
                            class="w-full rounded-xl border border-slate-200 px-3 py-2">
                    </div>
                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Kategori</label>
                            <select name="category" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
                                <option value="shopping_list">Daftar Belanja</option>
                                <option value="supplier_info">Info Supplier</option>
                                <option value="recipe_note">Catatan Resep</option>
                                <option value="general_ops">Operasional Umum</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Target Booth</label>
                            <select name="booth_id" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
                                <option value="">Semua Booth</option>
                                @foreach ($booths as $b)
                                    <option value="{{ $b->id }}">{{ $b->code }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Isi Catatan</label>
                        <textarea name="content" rows="4" required placeholder="Tulis detail supplier, daftar belanja, atau SOP..."
                            class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs"></textarea>
                    </div>
                    <button type="submit"
                        class="w-full rounded-xl bg-emerald-600 py-2.5 text-xs font-bold text-white hover:bg-emerald-700 active:scale-95 transition">
                        Simpan & Indeks ke AI
                    </button>
                </form>
            </div>
        </div>

        {{-- Notes List --}}
        <div class="lg:col-span-8 space-y-3">
            @forelse($notes as $note)
                <div
                    class="rounded-2xl border {{ $note->is_resolved ? 'border-slate-200 bg-slate-50/80 opacity-75' : 'border-slate-200 bg-white' }} p-5 shadow-2xs">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <div class="flex items-center gap-2">
                                <span
                                    class="rounded-full bg-amber-50 px-2.5 py-0.5 text-[10px] font-bold uppercase text-amber-800">{{ $note->category }}</span>
                                <span
                                    class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[10px] font-semibold text-slate-600">{{ $note->booth?->code ?? 'SEMUA BOOTH' }}</span>
                                @if ($note->is_resolved)
                                    <span
                                        class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-[10px] font-bold text-emerald-700">Selesai</span>
                                @endif
                            </div>
                            <h3
                                class="mt-2 text-base font-bold text-slate-900 {{ $note->is_resolved ? 'line-through' : '' }}">
                                {{ $note->title }}</h3>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <form method="POST" action="{{ route('owner.notes.toggle', $note) }}">
                                @csrf
                                <button type="submit"
                                    class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-semibold text-slate-700 hover:bg-emerald-50 hover:text-emerald-700">
                                    {{ $note->is_resolved ? 'Buka Lagi' : 'Tandai Selesai' }}
                                </button>
                            </form>
                            <form method="POST" action="{{ route('owner.notes.destroy', $note) }}"
                                data-confirm="Catatan ini akan dihapus permanen. Lanjutkan?" data-confirm-title="Hapus catatan" data-confirm-label="Ya, Hapus">
                                @csrf
                                @method('DELETE')
                                <button type="submit"
                                    class="rounded-lg px-2 py-1 text-xs font-semibold text-rose-600 hover:bg-rose-50">Hapus</button>
                            </form>
                        </div>
                    </div>
                    <p class="mt-2 text-sm text-slate-700 leading-relaxed">{{ $note->content }}</p>
                    <div class="mt-2 text-[11px] text-slate-400">Diperbarui {{ $note->updated_at->diffForHumans() }}</div>
                </div>
            @empty
                <div
                    class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500">
                    Belum ada catatan operasional. Tambahkan di formulir sebelah kiri!
                </div>
            @endforelse
        </div>
    </div>
@endsection
