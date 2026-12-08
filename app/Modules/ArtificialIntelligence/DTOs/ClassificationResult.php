<?php

namespace App\Modules\ArtificialIntelligence\DTOs;

use App\Modules\ArtificialIntelligence\Enums\MessageCategory;

final readonly class ClassificationResult
{
    public function __construct(
        public MessageCategory $category,
        public float $confidence,
        public string $model,
        public int $durationMs,
    ) {
    }
}