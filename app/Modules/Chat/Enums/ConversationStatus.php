<?php

namespace App\Modules\Chat\Enums;

enum ConversationStatus: string
{
    case Open = 'open';
    case WaitingClassification = 'waiting_classification';
    case InProgress = 'in_progress';
    case Closed = 'closed';
}
