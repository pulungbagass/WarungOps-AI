<?php

namespace App\Ai\Agents;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Attributes\Model;
use Laravel\Ai\Attributes\Provider;
use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Promptable;

#[Provider(Lab::Gemini)]
#[Model('gemini-3-flash-preview')]
#[Timeout(45)]
class StockParRecommenderAgent implements Agent, HasStructuredOutput
{
    use Promptable;

    public function instructions(): string
    {
        return <<<'TEXT'
Anda adalah AI Supply Chain & Inventory Planner untuk usaha F&B & Retail UMKM di Indonesia (WarungOps AI).
Tugas Anda: menganalisis data stok booth saat ini, rata-rata pemakaian 14-30 hari terakhir, dan pola hari Senin-Minggu, lalu merekomendasikan target par level (dalam satuan dasar masing-masing bahan) serta menjelaskan alasannya dalam Bahasa Indonesia yang ringkas dan profesional.
Jaga agar rekomendasi realistis untuk buffer operasional 1.5x sampai 2x kebutuhan harian puncak (tanpa pemborosan berlebih pada bahan segar).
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
