<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TicketResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'conversation_id' => $this->conversation_id,
            'category_id' => $this->category_id,
            'department_id' => $this->department_id,
            'operator_id' => $this->operator_id,
            'confidence' => $this->confidence,
            'status' => $this->status?->value,
            'created_at' => $this->created_at,
        ];
    }
}
