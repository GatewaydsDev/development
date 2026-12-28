<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MailboxReplyWatch extends Model
{
    public const PENDING_APPROVAL = 'pending_approval';

    public const PENDING_TEMPLATE = 'pending_template_approval';

    public const DRAFTED = 'drafted';

    public const SKIPPED = 'skipped';

    public const SNOOZED = 'snoozed';

    public const BLOCKED = 'blocked';

    public const SENT = 'sent';

    protected $fillable = [
        'user_id',
        'mailbox',
        'message_id',
        'message_key',
        'conversation_id',
        'status',
        'template_id',
        'proposed_template',
        'card',
        'snoozed_until',
        'approved_at',
        'sent_message_id',
    ];

    protected function casts(): array
    {
        return [
            'proposed_template' => 'array',
            'card' => 'array',
            'snoozed_until' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isActionable(): bool
    {
        if (in_array($this->status, [self::PENDING_APPROVAL, self::PENDING_TEMPLATE, self::DRAFTED], true)) {
            return true;
        }

        return $this->status === self::SNOOZED
            && $this->snoozed_until !== null
            && $this->snoozed_until->lte(now());
    }
}
