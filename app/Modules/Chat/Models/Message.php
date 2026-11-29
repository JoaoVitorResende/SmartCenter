<?php

namespace App\Modules\Chat\Models;

use App\Models\User;
use App\Modules\ArtificialIntelligence\Models\AiClassification;
use App\Modules\Chat\Enums\SenderType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Message extends Model
{
    protected $fillable = [
        'conversation_id',
        'sender_id',
        'sender_type',
        'content',
    ];

    protected function casts(): array
    {
        return [
            'sender_type' => SenderType::class,
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    // Nulo quando a mensagem é do sistema (sender_type = system).
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function classifications(): HasMany
    {
        return $this->hasMany(AiClassification::class);
    }
}
