<?php

namespace App\Modules\Departments\Models;

use App\Modules\Operators\Models\Operator;
use App\Modules\Tickets\Models\Category;
use App\Modules\Tickets\Models\Ticket;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Department extends Model
{
    protected $fillable = [
        'code',
        'name',
        'description',
        'is_triage',
    ];

    protected function casts(): array
    {
        return [
            'is_triage' => 'boolean',
        ];
    }

    public function operators(): HasMany
    {
        return $this->hasMany(Operator::class);
    }

    public function categories(): HasMany
    {
        return $this->hasMany(Category::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public static function triage(): self
    {
        return static::where('is_triage', true)->firstOrFail();
    }
}
