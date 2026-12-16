<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SecurityQuizAttempt extends Model
{
    public const SOURCE_DAILY = 'daily';

    public const SOURCE_REFRESHER = 'refresher';

    public const STATUS_PENDING = 'pending';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_RELEASED = 'released';

    protected $fillable = [
        'user_id',
        'quiz_on',
        'source',
        'status',
        'presented',
        'question_count',
        'correct_count',
        'score_percent',
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'quiz_on' => 'date',
            'presented' => 'array',
            'question_count' => 'integer',
            'correct_count' => 'integer',
            'score_percent' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function responses(): HasMany
    {
        return $this->hasMany(SecurityQuizResponse::class);
    }
}
