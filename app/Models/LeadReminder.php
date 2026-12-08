<?php

namespace App\Models;

use App\Models\Concerns\HasUuidRouteKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeadReminder extends Model
{
    use HasUuidRouteKey;

    public const KINDS = [
        'follow_up' => 'Follow-up',
        'reminder' => 'Reminder',
    ];

    protected $fillable = [
        'lead_id',
        'user_id',
        'kind',
        'note',
        'remind_at',
    ];

    protected function casts(): array
    {
        return [
            'remind_at' => 'datetime',
        ];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
