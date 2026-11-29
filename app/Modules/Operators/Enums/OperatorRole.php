<?php

namespace App\Modules\Operators\Enums;

enum OperatorRole: string
{
    case Agent = 'agent';
    case Supervisor = 'supervisor';
}
