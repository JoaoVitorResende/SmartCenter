<?php

namespace App\Modules\Tickets\Models;

use App\Modules\Chat\Models\Conversation;
use App\Modules\Departments\Models\Department;
use App\Modules\Operators\Models\Operator;
use App\Modules\Tickets\Enums\TicketStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ticket extends Model
{
    protected $fillable = [
        'conversation_id',
        'category_id',
        'department_id',
        'operator_id',
        'confidence',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'status' => TicketStatus::class,
            'confidence' => 'decimal:2',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    // Nulo enquanto o ticket está na triagem manual.
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    // Operador atual (nulo até alguém assumir).
    public function operator(): BelongsTo
    {
        return $this->belongsTo(Operator::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(TicketAssignment::class);
    }
}
