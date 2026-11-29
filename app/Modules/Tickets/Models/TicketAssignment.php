<?php

namespace App\Modules\Tickets\Models;

use App\Modules\Operators\Models\Operator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TicketAssignment extends Model
{
    protected $fillable = [
        'ticket_id',
        'from_operator_id',
        'to_operator_id',
        'reason',
    ];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function fromOperator(): BelongsTo
    {
        return $this->belongsTo(Operator::class, 'from_operator_id');
    }

    public function toOperator(): BelongsTo
    {
        return $this->belongsTo(Operator::class, 'to_operator_id');
    }
}
