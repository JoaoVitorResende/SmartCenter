<?php

namespace App\Modules\Chat\Enums;

enum SenderType: string
{
    case Customer = 'customer';
    case Operator = 'operator';
    case System = 'system';
}
