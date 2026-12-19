<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Booth;
use App\Models\OperationalNote;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OperationalNoteController extends Controller
{
    public function index(Request $request): View
    {
        $owner = $request->user();
        $booths = Booth::where('owner_id', $owner->id)->orderBy('code')->get();

        $notes = OperationalNote::with('booth')
            ->where('owner_id', $owner->id)
            ->orderBy('is_resolved')
            ->latest()
            ->get();

        return view('owner.notes', compact('notes', 'booths'));
    }

    public function store(Request $request): RedirectResponse
    {
        $owner = $request->user();

        $validated = $request->validate([
            'booth_id' => ['nullable', 'exists:booths,id'],
            'category' => ['required', 'in:shopping_list,supplier_info,recipe_note,general_ops'],
            'title' => ['required', 'string', 'max:150'],
            'content' => ['required', 'string'],
        ]);

        if (! empty($validated['booth_id'])) {
            Booth::where('owner_id', $owner->id)->findOrFail($validated['booth_id']);
        }

        OperationalNote::create([
            'owner_id' => $owner->id,
            'booth_id' => $validated['booth_id'] ?? null,
            'category' => $validated['category'],
            'title' => trim($validated['title']),
            'content' => trim($validated['content']),
            'is_resolved' => false,
        ]);

        return back()->with('success', 'Catatan operasional tersimpan & otomatis diindeks ke Semantic Search AI.');
    }

    public function toggleResolve(Request $request, OperationalNote $note): RedirectResponse
    {
        abort_unless((int) $note->owner_id === (int) $request->user()->id, 403);

        $note->update(['is_resolved' => ! $note->is_resolved]);

        return back()->with('success', 'Status catatan berhasil diperbarui.');
    }

    public function destroy(Request $request, OperationalNote $note): RedirectResponse
    {
        abort_unless((int) $note->owner_id === (int) $request->user()->id, 403);

        $note->delete();

        return back()->with('success', 'Catatan berhasil dihapus.');
    }
}
