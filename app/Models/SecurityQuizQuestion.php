<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SecurityQuizQuestion extends Model
{
    protected $fillable = [
        'code',
        'topic',
        'prompt',
        'explanation',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function choices(): HasMany
    {
        return $this->hasMany(SecurityQuizChoice::class)->orderBy('position');
    }
}
