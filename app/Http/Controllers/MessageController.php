<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMessageRequest;
use App\Http\Resources\MessageResource;
use App\Modules\Chat\Enums\ConversationStatus;
use App\Modules\Chat\Enums\SenderType;
use App\Modules\Chat\Events\MessageSent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MessageController extends Controller
{
    public function index(Request $request, int $id): JsonResponse
    {
        $user = $request->user();

        if ($user === null) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $conversation = $user->conversations()->find($id);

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

        $conversation = $user->conversations()->find($id);

        if ($conversation === null) {
            return response()->json(['message' => 'Conversation not found'], 404);
        }

        if ($conversation->status === ConversationStatus::Closed) {
            return response()->json(['message' => 'Conversation is closed'], 422);
        }

        // A mensagem é gravada antes de qualquer outra coisa (regra do documento).
        $message = $conversation->messages()->create([
            'sender_id' => $user->id,
            'sender_type' => SenderType::Customer,
            'content' => trim($request->validated('content')),
        ]);

        // Atualiza updated_at para a conversa subir na listagem.
        $conversation->touch();

        // Só depois de gravada a mensagem é publicada em tempo real.
        MessageSent::dispatch($message);

        return (new MessageResource($message))->response()->setStatusCode(201);
    }
}