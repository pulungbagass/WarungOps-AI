<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

trait HasVectorEmbedding
{
    public static function bootHasVectorEmbedding(): void
    {
        static::creating(function ($model): void {
            if (! isset($model->attributes['embedding'])) {
                $model->attributes['embedding'] = DB::connection()->getDriverName() === 'mariadb'
                    ? DB::raw("VEC_FromText('".static::zeroVectorText()."')")
                    : static::zeroVectorText();
            }
        });
    }

    public function initializeHasVectorEmbedding(): void
    {
        if (! in_array('embedding', $this->hidden, true)) {
            $this->hidden[] = 'embedding';
        }
    }

    public static function zeroVectorArray(): array
    {
        return array_fill(0, 768, 0.0);
    }

    public static function zeroVectorText(): string
    {
        return '['.implode(',', array_fill(0, 768, '0')).']';
    }

    public static function vectorToText(array $vector): string
    {
        $normalized = [];

        for ($i = 0; $i < 768; $i++) {
            $val = isset($vector[$i]) && is_numeric($vector[$i]) ? (float) $vector[$i] : 0.0;
            if (! is_finite($val)) {
                $val = 0.0;
            }
            $normalized[] = rtrim(rtrim(sprintf('%.6F', $val), '0'), '.') ?: '0';
        }

        return '['.implode(',', $normalized).']';
    }

    public function updateEmbeddingVector(array $vector): void
    {
        $table = $this->getTable();
        $keyName = $this->getKeyName();
        $vecText = static::vectorToText($vector);

        if (DB::connection()->getDriverName() === 'mariadb') {
            DB::update("UPDATE `{$table}` SET `embedding` = VEC_FromText(?) WHERE `{$keyName}` = ?", [$vecText, $this->getKey()]);
            return;
        }

        $this->newQuery()->whereKey($this->getKey())->update(['embedding' => $vecText]);
    }

    public function scopeNearestVectors(Builder $query, array $vector, int $limit = 10): Builder
    {
        $table = $this->getTable();
        $vecText = static::vectorToText($vector);

        if ($query->getQuery()->columns === null) {
            $query->select("{$table}.*");
        }

        if (DB::connection()->getDriverName() !== 'mariadb') {
            return $query->limit($limit);
        }

        return $query
            ->selectRaw("VEC_DISTANCE_COSINE(`{$table}`.`embedding`, VEC_FromText(?)) AS vector_distance", [$vecText])
            ->orderByRaw("VEC_DISTANCE_COSINE(`{$table}`.`embedding`, VEC_FromText(?)) ASC", [$vecText])
            ->limit($limit);
    }
}
