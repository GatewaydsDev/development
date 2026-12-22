<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmailSyncStaging extends Model
{
    protected $table = 'email_sync_staging';

    protected $fillable = [
        'user_id',
        'mailbox',
        'folder',
        'message_id',
        'message_key',
        'delta_token',
        'batch_id',
        'payload',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
        ];
    }
}
