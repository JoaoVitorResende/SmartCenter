<?php

namespace App\Modules\ArtificialIntelligence\Enums;

enum ClassificationStatus: string
{
    case Success = 'success';
    case LowConfidence = 'low_confidence';
    case InvalidOutput = 'invalid_output';
    case Failed = 'failed';
}
