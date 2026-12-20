<?php

namespace App\Modules\ArtificialIntelligence\Contracts;

use App\Modules\ArtificialIntelligence\DTOs\ClassificationResult;
use App\Modules\ArtificialIntelligence\Exceptions\ClassificationException;

interface MessageClassifierInterface
{
    /**
     * @throws ClassificationException quando o provedor falha ou devolve algo inválido
     */
    public function classify(string $message): ClassificationResult;
}
