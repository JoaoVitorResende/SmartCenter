<?php

namespace App\Http\Controllers;

use App\Http\Resources\ConversationResource;
use App\Modules\Chat\Enums\ConversationStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user === null) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $conversation = $user->conversations()->create([
            'status' => ConversationStatus::Open,
        ]);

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