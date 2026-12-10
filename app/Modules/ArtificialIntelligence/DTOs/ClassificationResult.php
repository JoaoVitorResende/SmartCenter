<?php

namespace App\Modules\ArtificialIntelligence\DTOs;

use App\Modules\ArtificialIntelligence\Enums\MessageCategory;

final readonly class ClassificationResult
{
    /**
     * @param array<string, mixed> $rawResponse
     */
    public function __construct(
        public MessageCategory $category,
        public float $confidence,
        public string $model,
        public int $durationMs,
        public array $rawResponse,
    ) {
    }
}