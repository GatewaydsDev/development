<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SecurityQuizProfile extends Model
{
    public const IN_TRAINING = 'in_training';

    public const PROFICIENT = 'proficient';

    protected $fillable = [
        'user_id',
        'status',
        'qualified_at',
        'reset_at',
        'refresher_dismissed_on',
    ];

    protected function casts(): array
    {
        return [
            'qualified_at' => 'datetime',
            'reset_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
