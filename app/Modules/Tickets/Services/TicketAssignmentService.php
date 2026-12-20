<?php

namespace App\Modules\Tickets\Services;

use App\Modules\Operators\Models\Operator;
use App\Modules\Tickets\Enums\TicketStatus;
use App\Modules\Tickets\Events\TicketAssigned;
use App\Modules\Tickets\Models\Ticket;
use App\Modules\Tickets\Models\TicketAssignment;
use Illuminate\Support\Facades\DB;

class TicketAssignmentService
{
    public function assign(int $ticketId, Operator $operator): Ticket
    {
        $ticket = DB::transaction(function () use ($ticketId, $operator) {
            // lockForUpdate: a segunda requisição espera a primeira terminar
            $ticket = Ticket::whereKey($ticketId)->lockForUpdate()->firstOrFail();

            abort_if(
                $ticket->department_id !== $operator->department_id,
                403,
                'Ticket de outro departamento.'
            );

            // Só tickets ainda não atendidos podem ser assumidos
            abort_if(
                ! in_array($ticket->status, [TicketStatus::Open, TicketStatus::PendingTriage], true),
                409,
                'Ticket não está disponível para atendimento.'
            );

            // Já foi assumido por outro operador (ou por este)
            abort_if($ticket->operator_id !== null, 409, 'Ticket já foi assumido.');

            $ticket->operator_id = $operator->id;
            $ticket->status = TicketStatus::Assigned;
            $ticket->save();

            TicketAssignment::create([
                'ticket_id' => $ticket->id,
                'from_operator_id' => null,
                'to_operator_id' => $operator->id,
                'reason' => 'Ticket assumido pelo operador.',
            ]);

            return $ticket;
        });

        // Fora da transação: só notifica depois do commit
        event(new TicketAssigned($ticket));

        return $ticket;
    }
}
