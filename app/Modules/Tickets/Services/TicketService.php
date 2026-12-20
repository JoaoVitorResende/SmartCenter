<?php

namespace App\Modules\Tickets\Services;

use App\Modules\Departments\Models\Department;
use App\Modules\Tickets\Enums\TicketStatus;
use App\Modules\Tickets\Events\TicketCreated;
use App\Modules\Tickets\Models\Category;
use App\Modules\Tickets\Models\Ticket;

class TicketService
{
    /**
     * Encaminha a conversa ao departamento da categoria.
     */
    public function routeByClassification(int $conversationId, Category $category, float $confidence): Ticket
    {
        $handled = $this->findHandledTicket($conversationId);

        if ($handled !== null) {
            return $handled;
        }

        $ticket = Ticket::updateOrCreate(
            ['conversation_id' => $conversationId],
            [
                'category_id' => $category->id,
                'department_id' => $category->department_id,
                'confidence' => round($confidence, 2),
                'status' => TicketStatus::Open,
            ],
        );

        $this->notifyIfNew($ticket);

        return $ticket;
    }

    /**
     * Manda a conversa para a fila de triagem manual (sem categoria definida).
     */
    public function sendToTriage(int $conversationId, ?float $confidence = null): Ticket
    {
        $handled = $this->findHandledTicket($conversationId);

        if ($handled !== null) {
            return $handled;
        }

        $ticket = Ticket::updateOrCreate(
            ['conversation_id' => $conversationId],
            [
                'category_id' => null,
                'department_id' => Department::triage()->id,
                'confidence' => $confidence !== null ? round($confidence, 2) : null,
                'status' => TicketStatus::PendingTriage,
            ],
        );

        $this->notifyIfNew($ticket);

        return $ticket;
    }

    /**
     * Avisa o painel do departamento só quando o ticket é novo
     * ou mudou de departamento (ex.: saiu da triagem).
     */
    private function notifyIfNew(Ticket $ticket): void
    {
        if ($ticket->wasRecentlyCreated || $ticket->wasChanged('department_id')) {
            event(new TicketCreated($ticket));
        }
    }

    /**
     * Ticket que já saiu da triagem (aberto, atribuído, resolvido...)
     * não é reescrito pela IA.
     */
    private function findHandledTicket(int $conversationId): ?Ticket
    {
        $ticket = Ticket::where('conversation_id', $conversationId)->first();

        if ($ticket !== null && $ticket->status !== TicketStatus::PendingTriage) {
            return $ticket;
        }

        return null;
    }
}
