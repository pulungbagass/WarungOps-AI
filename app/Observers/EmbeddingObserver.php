<?php

namespace App\Observers;

use App\Services\EmbeddingService;
use Illuminate\Database\Eloquent\Model;

class EmbeddingObserver
{
    public function __construct(
        protected EmbeddingService $embeddingService
    ) {}

    public function saved(Model $model): void
    {
        if (! EmbeddingService::$autoSyncEnabled) {
            return;
        }

        $this->embeddingService->syncModelEmbedding($model);
    }
}
