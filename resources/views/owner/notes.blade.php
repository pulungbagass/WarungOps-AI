@extends('layouts.app')
@section('title', 'Catatan Operasional AI')
@section('page_key', 'owner-notes')

@section('content')
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6"
         x-data="notesPage({ highlightId: {{ $highlightId ? $highlightId : 'null' }} })">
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
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Waktu Pengingat (Opsional)</label>
                        <input type="datetime-local" name="remind_at"
                            class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs text-slate-700">
                        <p class="mt-1 text-[11px] text-slate-400">Kosongkan untuk catatan biasa; isi jika ingin alarm pop-up otomatis.</p>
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
                @php $isHighlighted = $highlightId && (int) $highlightId === (int) $note->id; @endphp
                <div id="note-card-{{ $note->id }}"
                    class="rounded-2xl border p-5 shadow-2xs transition {{ $isHighlighted ? 'border-amber-400 bg-amber-50/40 ring-2 ring-amber-400/60' : ($note->is_resolved ? 'border-slate-200 bg-slate-50/80 opacity-75' : 'border-slate-200 bg-white') }}">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span
                                    class="rounded-full bg-amber-50 px-2.5 py-0.5 text-[10px] font-bold uppercase text-amber-800">{{ $note->category }}</span>
                                <span
                                    class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[10px] font-semibold text-slate-600">{{ $note->booth?->code ?? 'SEMUA BOOTH' }}</span>
                                @if ($note->remind_at)
                                    <span class="rounded-full px-2.5 py-0.5 text-[10px] font-bold {{ $note->is_resolved || $note->is_reminded ? 'bg-slate-100 text-slate-500' : 'bg-sky-50 text-sky-700 ring-1 ring-sky-200' }}">
                                        ⏰ {{ $note->remind_at->translatedFormat('d M Y, H:i') }} WIB
                                    </span>
                                @endif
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
                            <button type="button"
                                @click="openEdit({
                                    id: {{ $note->id }},
                                    title: @js($note->title),
                                    category: @js($note->category),
                                    booth_id: @js($note->booth_id ? (string) $note->booth_id : ''),
                                    content: @js($note->content),
                                    remind_at: @js($note->remind_at ? $note->remind_at->format('Y-m-d\TH:i') : '')
                                })"
                                class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                                Edit
                            </button>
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
                    <p class="mt-2 text-sm text-slate-700 leading-relaxed whitespace-pre-line">{{ $note->content }}</p>
                    <div class="mt-2 text-[11px] text-slate-400">Diperbarui {{ $note->updated_at->diffForHumans() }}</div>
                </div>
            @empty
                <div
                    class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500">
                    Belum ada catatan operasional. Tambahkan di formulir sebelah kiri!
                </div>
            @endforelse
        </div>

        {{-- Edit Note Modal --}}
        <div x-show="editing" x-cloak class="wo-modal" role="dialog" aria-modal="true" aria-label="Edit Catatan Operasional"
             @keydown.escape.window="editing = false">
            <div class="wo-backdrop bg-slate-900/50 backdrop-blur-xs" @click="editing = false"></div>
            <div class="wo-scroll" @click.self="editing = false">
                <div class="wo-center" @click.self="editing = false">
                    <div class="relative w-full max-w-md rounded-2xl bg-white p-5 shadow-2xl">
                        <div class="flex items-center justify-between border-b border-slate-100 pb-3 mb-4">
                            <h3 class="text-base font-bold text-slate-900">Edit Catatan Operasional</h3>
                            <button type="button" @click="editing = false" class="rounded-lg px-2 py-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700">×</button>
                        </div>
                        <form method="POST" :action="`/owner/notes/${editForm.id}`" class="space-y-3 text-sm">
                            @csrf
                            @method('PUT')
                            <div>
                                <label class="block text-xs font-semibold text-slate-600 mb-1">Judul Catatan</label>
                                <input type="text" name="title" x-model="editForm.title" required
                                    class="w-full rounded-xl border border-slate-200 px-3 py-2">
                            </div>
                            <div class="grid grid-cols-2 gap-2.5">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-600 mb-1">Kategori</label>
                                    <select name="category" x-model="editForm.category" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
                                        <option value="shopping_list">Daftar Belanja</option>
                                        <option value="supplier_info">Info Supplier</option>
                                        <option value="recipe_note">Catatan Resep</option>
                                        <option value="general_ops">Operasional Umum</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-600 mb-1">Target Booth</label>
                                    <select name="booth_id" x-model="editForm.booth_id" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
                                        <option value="">Semua Booth</option>
                                        @foreach ($booths as $b)
                                            <option value="{{ $b->id }}">{{ $b->code }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-600 mb-1">Waktu Pengingat (Opsional)</label>
                                <input type="datetime-local" name="remind_at" x-model="editForm.remind_at"
                                    class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs text-slate-700">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-600 mb-1">Isi Catatan</label>
                                <textarea name="content" rows="4" x-model="editForm.content" required
                                    class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs"></textarea>
                            </div>
                            <div class="flex justify-end gap-2 pt-2">
                                <button type="button" @click="editing = false"
                                    class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Batal</button>
                                <button type="submit"
                                    class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-bold text-white hover:bg-emerald-700">Simpan Perubahan</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
    function notesPage(cfg) {
        return {
            editing: false,
            editForm: { id: null, title: '', category: 'general_ops', booth_id: '', content: '', remind_at: '' },

            init() {
                if (cfg.highlightId) {
                    this.$nextTick(() => {
                        const el = document.getElementById(`note-card-${cfg.highlightId}`);
                        if (el) el.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    });
                }
            },

            openEdit(note) {
                this.editForm = { ...note };
                this.editing = true;
            },
        };
    }
</script>
@endpush
