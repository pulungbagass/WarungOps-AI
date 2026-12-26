<?php

namespace App\Services;

use App\Models\Booth;
use App\Models\OperationalNote;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;

class OperationalNoteService
{
    public const CATEGORIES = [
        'shopping_list',
        'supplier_info',
        'recipe_note',
        'general_ops',
    ];

    /**
     * Create an operational note scoped strictly to the given owner_id.
     * Triggers EmbeddingObserver automatically for 768-dim semantic search.
     *
     * @param  array{booth_id?: int|null, category?: string, title: string, content: string, remind_at?: string|Carbon|null}  $data
     */
    public function createNote(int $ownerId, array $data): OperationalNote
    {
        $boothId = ! empty($data['booth_id'])
            ? Booth::where('owner_id', $ownerId)->findOrFail((int) $data['booth_id'])->id
            : null;

        $category = in_array($data['category'] ?? '', self::CATEGORIES, true)
            ? $data['category']
            : 'general_ops';

        $remindAt = $this->parseRemindAt($data['remind_at'] ?? null);

        return OperationalNote::create([
            'owner_id' => $ownerId,
            'booth_id' => $boothId,
            'category' => $category,
            'title' => trim((string) $data['title']),
            'content' => trim((string) $data['content']),
            'is_resolved' => false,
            'remind_at' => $remindAt,
            'is_reminded' => false,
        ]);
    }

    /**
     * Update an existing operational note.
     *
     * @param  array{booth_id?: int|null, category?: string, title: string, content: string, remind_at?: string|Carbon|null}  $data
     */
    public function updateNote(OperationalNote $note, array $data): OperationalNote
    {
        $boothId = ! empty($data['booth_id'])
            ? Booth::where('owner_id', $note->owner_id)->findOrFail((int) $data['booth_id'])->id
            : null;

        $category = in_array($data['category'] ?? '', self::CATEGORIES, true)
            ? $data['category']
            : $note->category;

        $remindAt = $this->parseRemindAt($data['remind_at'] ?? null);
        $remindChanged = $remindAt?->toDateTimeString() !== $note->remind_at?->toDateTimeString();

        $note->update([
            'booth_id' => $boothId,
            'category' => $category,
            'title' => trim((string) $data['title']),
            'content' => trim((string) $data['content']),
            'remind_at' => $remindAt,
            'is_reminded' => $remindAt === null ? false : ($remindChanged ? false : $note->is_reminded),
        ]);

        return $note->fresh('booth');
    }

    /**
     * Fetch due, unacknowledged, unresolved alarms for the owner.
     *
     * @return Collection<int, OperationalNote>
     */
    public function dueAlarms(int $ownerId): Collection
    {
        return OperationalNote::with('booth')
            ->where('owner_id', $ownerId)
            ->whereNotNull('remind_at')
            ->where('remind_at', '<=', now())
            ->where('is_reminded', false)
            ->where('is_resolved', false)
            ->orderBy('remind_at')
            ->limit(10)
            ->get();
    }

    /**
     * Snooze an alarm by pushing remind_at forward.
     */
    public function snoozeAlarm(OperationalNote $note, int $minutes = 10): OperationalNote
    {
        $note->update([
            'remind_at' => now()->addMinutes($minutes),
            'is_reminded' => false,
        ]);

        return $note->fresh();
    }

    /**
     * Acknowledge an alarm and mark the operational note as resolved.
     */
    public function acknowledgeAlarm(OperationalNote $note): OperationalNote
    {
        $note->update([
            'is_reminded' => true,
            'is_resolved' => true,
        ]);

        return $note->fresh();
    }

    protected function parseRemindAt(mixed $value): ?Carbon
    {
        if (empty($value)) {
            return null;
        }

        if ($value instanceof Carbon) {
            return $value->copy()->timezone(config('app.timezone', 'Asia/Jakarta'));
        }

        return Carbon::parse((string) $value, config('app.timezone', 'Asia/Jakarta'));
    }
}
