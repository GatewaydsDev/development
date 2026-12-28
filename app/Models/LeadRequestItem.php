<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeadRequestItem extends Model
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const DISMISSED = 'dismissed';

    public const STATUSES = [
        self::PENDING,
        self::APPROVED,
        self::DISMISSED,
    ];

    protected $fillable = [
        'lead_id',
        'term',
        'group_label',
        'excerpt',
        'status',
        'position',
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }
}
