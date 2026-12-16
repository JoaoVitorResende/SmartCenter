<?php

namespace App\Modules\Tickets\Events;

use App\Modules\Tickets\Models\Ticket;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

class TicketCreated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public Ticket $ticket)
    {
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel('departments.' . $this->ticket->department_id)];
    }

    public function broadcastAs(): string
    {
        return 'TicketCreated';
    }

    public function broadcastWith(): array
    {
        return [
            'id' => $this->ticket->id,
            'conversation_id' => $this->ticket->conversation_id,
            'category_id' => $this->ticket->category_id,
            'department_id' => $this->ticket->department_id,
            'confidence' => $this->ticket->confidence,
            'status' => $this->ticket->status->value,
        ];
    }
}