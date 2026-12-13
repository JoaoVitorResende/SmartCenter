<?php

use App\Modules\Chat\Models\Conversation;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('conversations.{conversationId}', function ($user, $conversationId) {
    if (!is_numeric($conversationId)) {
        return false;
    }

    $conversation = Conversation::find((int) $conversationId);

    if ($conversation === null) {
        return false;
    }

    // Por enquanto só o dono da conversa.
    // Operadores entram na Fase 6.
    return (int) $user->id === (int) $conversation->user_id;
});

Broadcast::channel('departments.{departmentId}', function ($user, $departmentId) {
    if (!is_numeric($departmentId)) {
        return false;
    }

    $operator = $user->operator;

    if ($operator === null) {
        return false;
    }

    return (int) $operator->department_id === (int) $departmentId;
});