<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMessageRequest;
use App\Http\Resources\ConversationResource;
use App\Modules\ArtificialIntelligence\Jobs\ClassifyMessageJob;
use App\Modules\Chat\Enums\ConversationStatus;
use App\Modules\Chat\Enums\SenderType;
use App\Modules\Chat\Events\MessageSent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class ConversationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user === null) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $conversations = $user->conversations()->latest('updated_at')->get();

        return ConversationResource::collection($conversations)->response();
    }

    public function store(StoreMessageRequest $request): JsonResponse
    {
        $user = $request->user();

        if ($user === null) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        // Conversa e primeira mensagem são gravadas juntas:
        // a mensagem só é considerada recebida depois de persistida.
        $result = DB::transaction(function () use ($user, $request) {
            $conversation = $user->conversations()->create([
                'status' => ConversationStatus::Open,
            ]);

            $message = $conversation->messages()->create([
                'sender_id' => $user->id,
                'sender_type' => SenderType::Customer,
                'content' => trim($request->validated('content')),
            ]);

            return ['conversation' => $conversation, 'message' => $message];
        });

        // Só depois do commit a mensagem segue para o tempo real e para a classificação.
        // Se a fila ou o Reverb falharem, a mensagem já está salva:
        // registra o erro e não derruba a resposta.
        try {
            MessageSent::dispatch($result['message']);
        } catch (Throwable $e) {
            report($e);
        }

        try {
            ClassifyMessageJob::dispatch($result['message']->id);
        } catch (Throwable $e) {
            report($e);
        }

        return (new ConversationResource($result['conversation']))->response()->setStatusCode(201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $user = $request->user();

        if ($user === null) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $conversation = $user->conversations()->find($id);

        if ($conversation === null) {
            return response()->json(['message' => 'Conversation not found'], 404);
        }

        return (new ConversationResource($conversation))->response();
    }
}
