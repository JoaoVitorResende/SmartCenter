<?php

namespace App\Modules\ArtificialIntelligence\Models;

use App\Modules\ArtificialIntelligence\Enums\ClassificationStatus;
use App\Modules\Chat\Models\Message;
use App\Modules\Tickets\Models\Category;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiClassification extends Model
{
    protected $fillable = [
        'message_id',
        'category_id',
        'confidence',
        'model',
        'duration_ms',
        'status',
        'raw_response',
        'error',
    ];

    protected function casts(): array
    {
        return [
            'status' => ClassificationStatus::class,
            'confidence' => 'decimal:2',
            'raw_response' => 'array',
        ];
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    // Nulo quando a saída da IA foi inválida ou a chamada falhou.
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
