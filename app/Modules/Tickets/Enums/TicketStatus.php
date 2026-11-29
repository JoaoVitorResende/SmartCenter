<?php

namespace App\Modules\Tickets\Enums;

enum TicketStatus: string
{
    case PendingTriage = 'pending_triage';
    case Open = 'open';
    case Assigned = 'assigned';
    case Resolved = 'resolved';
    case Closed = 'closed';
}
