<?php

namespace App\Modules\Operators\Models;

use App\Models\User;
use App\Modules\Departments\Models\Department;
use App\Modules\Operators\Enums\OperatorRole;
use App\Modules\Tickets\Models\Ticket;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Operator extends Model
{
    protected $fillable = [
        'user_id',
        'department_id',
        'role',
    ];

    protected function casts(): array
    {
        return [
            'role' => OperatorRole::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }
}
