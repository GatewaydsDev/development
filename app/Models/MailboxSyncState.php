<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MailboxSyncState extends Model
{
    protected $fillable = [
        'user_id',
        'mailbox',
        'folder',
        'delta_token',
        'last_synced_at',
    ];

    protected function casts(): array
    {
        return [
            'last_synced_at' => 'datetime',
        ];
    }
}
