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

    public const TYPES = [
        'phone' => 'Phone call',
        'email' => 'Email',
        'meeting' => 'Meeting',
        'visit' => 'Site visit',
        'text' => 'Text message',
        'other' => 'Other',
    ];

    public const OUTCOMES = [
        'reached' => 'Spoke with them',
        'message' => 'Left a message',
        'no_answer' => 'No answer',
        'sent' => 'Sent',
        'waiting' => 'Waiting on them',
        'done' => 'Done',
    ];

    protected $fillable = [
        'lead_id',
        'user_id',
        'kind',
        'follow_up_type',
        'subject',
        'outcome',
        'note',
        'remind_at',
        'next_on',
    ];

    protected function casts(): array
    {
        return [
            'remind_at' => 'datetime',
            'next_on' => 'date',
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
