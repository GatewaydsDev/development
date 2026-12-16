<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SecurityQuizChoice extends Model
{
    protected $fillable = [
        'security_quiz_question_id',
        'code',
        'label',
        'is_correct',
        'position',
    ];

    protected function casts(): array
    {
        return [
            'is_correct' => 'boolean',
            'position' => 'integer',
        ];
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(SecurityQuizQuestion::class, 'security_quiz_question_id');
    }
}
