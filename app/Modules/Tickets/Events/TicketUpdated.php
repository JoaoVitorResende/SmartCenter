<?php

namespace App\Modules\Tickets\Events;

use App\Modules\Tickets\Models\Ticket;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

class TicketUpdated implements ShouldBroadcast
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
        return 'TicketUpdated';
    }

    public function broadcastWith(): array
    {
        return [
            'id' => $this->ticket->id,
            'status' => $this->ticket->status->value,
        ];
    }
}