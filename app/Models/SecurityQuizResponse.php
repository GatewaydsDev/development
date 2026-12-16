<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SecurityQuizResponse extends Model
{
    protected $fillable = [
        'security_quiz_attempt_id',
        'security_quiz_question_id',
        'security_quiz_choice_id',
        'is_correct',
        'answered_at',
    ];

    protected function casts(): array
    {
        return [
            'is_correct' => 'boolean',
            'answered_at' => 'datetime',
        ];
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(SecurityQuizAttempt::class, 'security_quiz_attempt_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(SecurityQuizQuestion::class, 'security_quiz_question_id');
    }

    public function choice(): BelongsTo
    {
        return $this->belongsTo(SecurityQuizChoice::class, 'security_quiz_choice_id');
    }
}
