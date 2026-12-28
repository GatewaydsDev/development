<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MailboxReplyWatchState extends Model
{
    protected $fillable = [
        'user_id',
        'mailbox',
        'delta_token',
        'last_message_id',
        'last_received_at',
        'last_polled_at',
        'paused_reason',
        'backlog',
    ];

    protected function casts(): array
    {
        return [
            'last_received_at' => 'datetime',
            'last_polled_at' => 'datetime',
            'backlog' => 'array',
        ];
    }
}
