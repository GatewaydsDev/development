<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SecurityManualAcknowledgment extends Model
{
    protected $fillable = [
        'security_manual_id',
        'user_id',
        'acknowledged_at',
        'ip_address',
        'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'acknowledged_at' => 'datetime',
        ];
    }

    public function manual(): BelongsTo
    {
        return $this->belongsTo(SecurityManual::class, 'security_manual_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
