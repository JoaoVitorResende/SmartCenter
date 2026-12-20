<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMessageRequest;
use App\Http\Resources\MessageResource;
use App\Models\User;
use App\Modules\ArtificialIntelligence\Jobs\ClassifyMessageJob;
use App\Modules\Chat\Enums\ConversationStatus;
use App\Modules\Chat\Enums\SenderType;
use App\Modules\Chat\Events\MessageSent;
use App\Modules\Chat\Models\Conversation;
use App\Modules\Tickets\Enums\TicketStatus;
use App\Modules\Tickets\Models\Ticket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class MessageController extends Controller
{
    public function index(Request $request, int $id): JsonResponse
    {
        $user = $request->user();

        if ($user === null) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $conversation = $this->findAccessibleConversation($user, $id);

        if ($conversation === null) {
            return response()->json(['message' => 'Conversation not found'], 404);
        }

        $messages = $conversation->messages()->orderBy('id')->get();

        return MessageResource::collection($messages)->response();
    }

    public function store(StoreMessageRequest $request, int $id): JsonResponse
    {
        $user = $request->user();

        if ($user === null) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $conversation = $this->findAccessibleConversation($user, $id);

        if ($conversation === null) {
            return response()->json(['message' => 'Conversation not found'], 404);
        }

        if ($conversation->status === ConversationStatus::Closed) {
            return response()->json(['message' => 'Conversation is closed'], 422);
        }

        $isOperator = $user->isOperator();

        // O operador só responde enquanto o ticket está atribuído a ele
        // (resolvido ou fechado não aceita mais respostas).
        if ($isOperator) {
            $ticket = Ticket::where('conversation_id', $conversation->id)->first();

            if ($ticket === null || $ticket->status !== TicketStatus::Assigned) {
                return response()->json(['message' => 'Ticket is not open for replies'], 422);
            }
        }

        // A mensagem é gravada antes de qualquer outra coisa (regra do documento).
        $message = $conversation->messages()->create([
            'sender_id' => $user->id,
            'sender_type' => $isOperator ? SenderType::Operator : SenderType::Customer,
            'content' => trim($request->validated('content')),
        ]);

        // Atualiza updated_at para a conversa subir na listagem.
        $conversation->touch();

        // Se a fila ou o Reverb falharem, a mensagem já está salva:
        // registra o erro e não derruba a resposta.
        try {
            MessageSent::dispatch($message);
        } catch (Throwable $e) {
            report($e);
        }

        // Só mensagens de cliente passam pela classificação da IA.
        if (! $isOperator) {
            try {
                ClassifyMessageJob::dispatch($message->id);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return (new MessageResource($message))->response()->setStatusCode(201);
    }

    /**
     * Cliente: só as próprias conversas.
     * Operador: só a conversa de um ticket que ele assumiu.
     */
    private function findAccessibleConversation(User $user, int $id): ?Conversation
    {
        if ($user->isOperator()) {
            $operator = $user->operator;

            if ($operator === null) {
                return null;
            }

            $assignedToOperator = Ticket::where('conversation_id', $id)
                ->where('operator_id', $operator->id)
                ->exists();

            return $assignedToOperator ? Conversation::find($id) : null;
        }

        return $user->conversations()->find($id);
    }
}
