<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMessageRequest;
use App\Http\Resources\ConversationResource;
use App\Modules\Chat\Enums\ConversationStatus;
use App\Modules\Chat\Enums\SenderType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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
        $conversation = DB::transaction(function () use ($user, $request) {
            $conversation = $user->conversations()->create([
                'status' => ConversationStatus::Open,
            ]);

            $conversation->messages()->create([
                'sender_id' => $user->id,
                'sender_type' => SenderType::Customer,
                'content' => trim($request->validated('content')),
            ]);

            return $conversation;
        });

        return (new ConversationResource($conversation))->response()->setStatusCode(201);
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