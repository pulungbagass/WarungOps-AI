<?php

namespace App\Services;

use App\Models\Concerns\HasVectorEmbedding;
use App\Models\Ingredient;
use App\Models\Menu;
use App\Models\OperationalNote;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Laravel\Ai\Embeddings;
use Laravel\Ai\Enums\Lab;
use Throwable;

class EmbeddingService
{
    public static bool $autoSyncEnabled = true;

    /**
     * Generate a 768-dimensional embedding vector via Laravel AI SDK (Gemini).
     * Safely falls back to a 768-dim zero vector if API is rate-limited or unavailable.
     *
     * @return array<int, float>
     */
    public function embedText(string $text): array
    {
        $cleaned = trim($text);
        if ($cleaned === '') {
            return HasVectorEmbedding::zeroVectorArray();
        }

        if (blank(config('ai.providers.gemini.key'))) {
            return HasVectorEmbedding::zeroVectorArray();
        }

        $modelsToTry = array_values(array_unique([
            config('ai.providers.gemini.models.embeddings.default', 'gemini-embedding-001'),
            'gemini-embedding-2',
            'text-embedding-004',
        ]));

        foreach ($modelsToTry as $model) {
            try {
                $response = Embeddings::for([$cleaned])
                    ->dimensions(768)
                    ->cache()
                    ->timeout(12)
                    ->generate(provider: Lab::Gemini, model: $model);

                $vector = $response->first();
                if (is_array($vector) && count($vector) === 768) {
                    return array_map(fn ($v): float => (float) $v, $vector);
                }
            } catch (Throwable $e) {
                Log::warning('Gemini embedding attempt failed.', [
                    'model' => $model,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return HasVectorEmbedding::zeroVectorArray();
    }

    /**
     * Build semantic text for a domain model and persist its 768-dim VECTOR into MariaDB.
     */
    public function syncModelEmbedding(Model $model): void
    {
        $text = $this->buildIndexText($model);
        if ($text === '') {
            return;
        }

        $vector = $this->embedText($text);

        if (method_exists($model, 'updateEmbeddingVector')) {
            $model->updateEmbeddingVector($vector);
        }
    }

    public function buildIndexText(Model $model): string
    {
        if ($model instanceof Ingredient) {
            $model->loadMissing('baseUnit', 'displayUnit');

            return trim(implode(' | ', array_filter([
                "Bahan: {$model->name}",
                "SKU: {$model->sku}",
                "Tipe: {$model->item_type}",
                $model->description ? "Deskripsi: {$model->description}" : null,
                $model->displayUnit ? "Satuan: {$model->displayUnit->name} ({$model->displayUnit->symbol})" : null,
            ])));
        }

        if ($model instanceof Menu) {
            $model->loadMissing('category', 'recipes.ingredient');
            $recipeNames = $model->recipes
                ->map(fn ($r) => $r->ingredient?->name)
                ->filter()
                ->implode(', ');

            return trim(implode(' | ', array_filter([
                "Menu: {$model->name}",
                "SKU: {$model->sku}",
                $model->category ? "Kategori: {$model->category->name}" : null,
                "Tipe Pemenuhan: {$model->fulfillment_type}",
                $model->description ? "Deskripsi: {$model->description}" : null,
                $recipeNames !== '' ? "Komposisi Bahan: {$recipeNames}" : null,
            ])));
        }

        if ($model instanceof OperationalNote) {
            $model->loadMissing('booth');

            return trim(implode(' | ', array_filter([
                "Catatan Operasional: {$model->title}",
                "Kategori: {$model->category}",
                $model->booth ? "Booth: {$model->booth->name}" : 'Semua Booth',
                "Isi: {$model->content}",
            ])));
        }

        return '';
    }
}
