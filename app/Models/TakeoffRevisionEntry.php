<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TakeoffRevisionEntry extends Model
{
    protected $fillable = [
        'takeoff_id',
        'number',
        'status',
        'revised_by',
        'user_id',
        'notes',
        'revised_on',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'revised_on' => 'date',
        ];
    }

    public function takeoff(): BelongsTo
    {
        return $this->belongsTo(Takeoff::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
