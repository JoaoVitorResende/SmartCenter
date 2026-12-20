<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $operatorLoaded = $this->relationLoaded('operator');

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role?->value,
            // Só preenchidos quando a relação foi carregada (login e /me).
            'operator_id' => $operatorLoaded ? $this->operator?->id : null,
            'department_id' => $operatorLoaded ? $this->operator?->department_id : null,
            'created_at' => $this->created_at,
        ];
    }
}
