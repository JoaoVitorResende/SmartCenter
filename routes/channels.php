<?php

use App\Modules\Chat\Models\Conversation;
use App\Modules\Tickets\Models\Ticket;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('conversations.{conversationId}', function ($user, $conversationId) {
    if (! is_numeric($conversationId)) {
        return false;
    }

    $conversation = Conversation::find((int) $conversationId);

    if ($conversation === null) {
        return false;
    }

    // Dono da conversa
    if ((int) $user->id === (int) $conversation->user_id) {
        return true;
    }

    // Operador que assumiu o ticket da conversa
    $operator = $user->operator;

    if ($operator === null) {
        return false;
    }

    return Ticket::where('conversation_id', $conversation->id)
        ->where('operator_id', $operator->id)
        ->exists();
});

Broadcast::channel('departments.{departmentId}', function ($user, $departmentId) {
    if (! is_numeric($departmentId)) {
        return false;
    }

    $operator = $user->operator;

    if ($operator === null) {
        return false;
    }

    return (int) $operator->department_id === (int) $departmentId;
});
