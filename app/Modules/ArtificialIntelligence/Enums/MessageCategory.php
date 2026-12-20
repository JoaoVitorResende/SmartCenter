<?php

namespace App\Modules\ArtificialIntelligence\Enums;

enum MessageCategory: string
{
    case Complaint = 'COMPLAINT';
    case Refund = 'REFUND';
    case Billing = 'BILLING';
    case Service = 'SERVICE';
    case TechnicalSupport = 'TECHNICAL_SUPPORT';
}
