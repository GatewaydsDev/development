<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectStatusUpdate extends Model
{
    public const TYPES = [
        'status_change',
        'follow_up',
        'pricing',
        'note',
    ];

    protected $fillable = [
        'project_id',
        'user_id',
        'update_type',
        'body',
        'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'recorded_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
