<?php

namespace App\Models;

use App\Modules\Chat\Models\Conversation;
use App\Modules\Operators\Models\Operator;
use App\Modules\Users\Enums\UserRole;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    // "role" fica de fora do fillable de propósito: evita que alguém
    // se cadastre como admin enviando role no corpo da requisição.
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
        ];
    }

    public function operator(): HasOne
    {
        return $this->hasOne(Operator::class);
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    public function isCustomer(): bool
    {
        return $this->role === UserRole::Customer;
    }

    public function isOperator(): bool
    {
        return $this->role === UserRole::Operator;
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }
}
