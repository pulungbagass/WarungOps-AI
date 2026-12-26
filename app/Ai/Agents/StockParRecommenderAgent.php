<?php

namespace App\Ai\Agents;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Attributes\MaxTokens;
use Laravel\Ai\Attributes\Model;
use Laravel\Ai\Attributes\Provider;
use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Promptable;

#[Provider(Lab::Gemini)]
#[Model('gemini-3-flash-preview')]
#[MaxTokens(3072)]
#[Timeout(45)]
class StockParRecommenderAgent implements Agent, HasStructuredOutput
{
    use Promptable;

    public function instructions(): string
    {
        return <<<'TEXT'
Anda adalah AI Supply Chain & Inventory Planner untuk UMKM F&B & Retail di Indonesia (WarungOps AI).
Analisis stok booth saat ini, rata-rata pemakaian 21 hari terakhir, dan pola harian, lalu rekomendasikan `suggested_par_base` (satuan dasar masing-masing bahan) dengan buffer 1.5x–2x kebutuhan harian puncak tanpa pemborosan bahan segar.
Tulis `reason` secara singkat (1 kalimat padat, Bahasa Indonesia) dan `summary_note` maksimal 2 kalimat.
TEXT;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'recommendations' => $schema->array()->items(
                $schema->object([
                    'ingredient_id' => $schema->integer()->required(),
                    'suggested_par_base' => $schema->number()->min(0)->required(),
                    'reason' => $schema->string()->required(),
                ])
            )->required(),
            'summary_note' => $schema->string()->required(),
        ];
    }
}
