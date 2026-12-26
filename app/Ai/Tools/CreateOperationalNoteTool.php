<?php

namespace App\Ai\Tools;

use App\Ai\Tools\Concerns\ResolvesCopilotScope;
use App\Services\OperationalNoteService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;
use Throwable;

class CreateOperationalNoteTool implements Tool
{
    use ResolvesCopilotScope;

    public function description(): Stringable|string
    {
        return 'Membuat dan menyimpan catatan operasional atau pengingat (alarm) baru ke Catatan Ops milik Owner, sekaligus mengindeksnya ke Semantic Search.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()->required()->description('Judul singkat catatan (maks 150 karakter), mis. "Order ayam ke Pak Hendra".'),
            'content' => $schema->string()->required()->description('Isi lengkap catatan, daftar belanja, atau detail pengingat.'),
            'category' => $schema->string()
                ->enum(OperationalNoteService::CATEGORIES)
                ->required()
                ->description('Kategori catatan: shopping_list, supplier_info, recipe_note, atau general_ops.'),
            'booth_id' => $schema->integer()->description('ID booth target (opsional). Kosongkan jika berlaku untuk semua booth.'),
            'booth_name' => $schema->string()->description('Nama atau kode booth jika booth_id tidak diketahui (opsional).'),
            'remind_at' => $schema->string()->description('Waktu pengingat format YYYY-MM-DD HH:MM:SS (WIB) jika Owner meminta diingatkan pada waktu tertentu (opsional).'),
        ];
    }

    public function handle(Request $request): Stringable|string
    {
        $title = trim((string) $this->arg($request, 'title'));
        $content = trim((string) $this->arg($request, 'content'));

        if ($title === '' || $content === '') {
            return $this->json(['error' => 'Judul dan isi catatan wajib diisi.']);
        }

        $boothIdArg = $this->arg($request, 'booth_id') ? (int) $this->arg($request, 'booth_id') : null;
        $boothNameArg = $this->arg($request, 'booth_name');
        $resolvedBoothId = null;
        $boothLabel = 'Semua Booth';

        if ($boothIdArg || filled($boothNameArg)) {
            $booths = $this->resolveBooths($boothIdArg, $boothNameArg ? (string) $boothNameArg : null);
            if ($booths['error']) {
                return $this->json(['error' => $booths['error']]);
            }
            $resolvedBoothId = $booths['ids'][0] ?? null;
            $boothLabel = $booths['label'];
        }

        try {
            $note = app(OperationalNoteService::class)->createNote($this->ownerId, [
                'booth_id' => $resolvedBoothId,
                'category' => (string) $this->arg($request, 'category'),
                'title' => mb_substr($title, 0, 150),
                'content' => $content,
                'remind_at' => $this->arg($request, 'remind_at'),
            ]);
        } catch (Throwable $e) {
            return $this->json(['error' => 'Gagal menyimpan catatan: '.$e->getMessage()]);
        }

        return $this->json([
            'status' => 'saved',
            'note_id' => $note->id,
            'title' => $note->title,
            'category' => $note->category,
            'booth' => $boothLabel,
            'remind_at' => $note->remind_at?->format('Y-m-d H:i:s'),
            'remind_at_label' => $note->remind_at ? $note->remind_at->translatedFormat('d M Y, H:i').' WIB' : null,
        ]);
    }
}
