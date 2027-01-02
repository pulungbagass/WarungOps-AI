<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Booth;
use App\Models\OperationalNote;
use App\Services\OperationalNoteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OperationalNoteController extends Controller
{
    public function __construct(
        protected OperationalNoteService $noteService
    ) {}

    public function index(Request $request): View
    {
        $owner = $request->user();
        $booths = Booth::where('owner_id', $owner->id)->orderBy('code')->get();
        $highlightId = $request->query('highlight') ? (int) $request->query('highlight') : null;

        $notes = OperationalNote::with('booth')
            ->where('owner_id', $owner->id)
            ->orderBy('is_resolved')
            ->latest()
            ->get();

        return view('owner.notes', compact('notes', 'booths', 'highlightId'));
    }

    public function store(Request $request): RedirectResponse
    {
        $owner = $request->user();

        $validated = $request->validate([
            'booth_id' => ['nullable', Rule::exists('booths', 'id')->where('owner_id', $owner->id)],
            'category' => ['required', 'in:shopping_list,supplier_info,recipe_note,general_ops'],
            'title' => ['required', 'string', 'max:150'],
            'content' => ['required', 'string'],
            'remind_at' => ['nullable', 'date'],
        ]);

        $this->noteService->createNote($owner->id, $validated);

        return back()->with('success', 'Catatan operasional tersimpan & otomatis diindeks ke Semantic Search AI.');
    }

    public function update(Request $request, OperationalNote $note): RedirectResponse
    {
        abort_unless((int) $note->owner_id === (int) $request->user()->id, 403);

        $validated = $request->validate([
            'booth_id' => ['nullable', Rule::exists('booths', 'id')->where('owner_id', $request->user()->id)],
            'category' => ['required', 'in:shopping_list,supplier_info,recipe_note,general_ops'],
            'title' => ['required', 'string', 'max:150'],
            'content' => ['required', 'string'],
            'remind_at' => ['nullable', 'date'],
        ]);

        $this->noteService->updateNote($note, $validated);

        return back()->with('success', 'Catatan operasional berhasil diperbarui.');
    }

    public function toggleResolve(Request $request, OperationalNote $note): RedirectResponse
    {
        abort_unless((int) $note->owner_id === (int) $request->user()->id, 403);

        $nextResolved = ! $note->is_resolved;
        $note->update([
            'is_resolved' => $nextResolved,
            'is_reminded' => $nextResolved ? true : $note->is_reminded,
        ]);

        return back()->with('success', 'Status catatan berhasil diperbarui.');
    }

    public function destroy(Request $request, OperationalNote $note): RedirectResponse
    {
        abort_unless((int) $note->owner_id === (int) $request->user()->id, 403);

        $note->delete();

        return back()->with('success', 'Catatan berhasil dihapus.');
    }

    public function dueAlarms(Request $request): JsonResponse
    {
        $owner = $request->user();
        $alarms = $this->noteService->dueAlarms($owner->id)->map(fn (OperationalNote $note): array => [
            'id' => $note->id,
            'title' => $note->title,
            'content' => $note->content,
            'category' => $note->category,
            'booth_code' => $note->booth?->code ?? 'SEMUA BOOTH',
            'booth_name' => $note->booth?->name ?? 'Semua Booth',
            'remind_at_iso' => $note->remind_at?->toIso8601String(),
            'remind_at_label' => $note->remind_at?->translatedFormat('d M Y, H:i') . ' WIB',
            'url' => route('owner.notes.index', ['highlight' => $note->id]),
        ])->values();

        return response()->json(['alarms' => $alarms]);
    }

    public function snooze(Request $request, OperationalNote $note): JsonResponse
    {
        abort_unless((int) $note->owner_id === (int) $request->user()->id, 403);

        $updated = $this->noteService->snoozeAlarm($note, 10);

        return response()->json([
            'ok' => true,
            'remind_at_label' => $updated->remind_at?->translatedFormat('d M Y, H:i') . ' WIB',
        ]);
    }

    public function acknowledge(Request $request, OperationalNote $note): JsonResponse
    {
        abort_unless((int) $note->owner_id === (int) $request->user()->id, 403);

        $this->noteService->acknowledgeAlarm($note);

        return response()->json(['ok' => true]);
    }
}
