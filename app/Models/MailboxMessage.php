<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MailboxMessage extends Model
{
    protected $fillable = [
        'user_id',
        'mailbox',
        'folder',
        'message_key',
        'message_id',
        'conversation_id',
        'from_name',
        'from_email',
        'sender',
        'subject',
        'preview',
        'recipients',
        'received_at',
        'sent_at',
        'is_read',
        'has_attachments',
        'body_text',
        'body_html',
        'attachments',
        'images',
        'body_fetched_at',
    ];

    protected function casts(): array
    {
        return [
            'recipients' => 'array',
            'attachments' => 'array',
            'images' => 'array',
            'is_read' => 'boolean',
            'has_attachments' => 'boolean',
            'received_at' => 'datetime',
            'sent_at' => 'datetime',
            'body_fetched_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
