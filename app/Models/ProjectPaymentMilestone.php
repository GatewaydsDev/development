<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectPaymentMilestone extends Model
{
    public const DIRECTIONS = [
        'receivable',
        'payable',
    ];

    protected $fillable = [
        'project_id',
        'direction',
        'label',
        'percentage',
        'amount',
        'expected_date',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'percentage' => 'decimal:2',
            'amount' => 'decimal:2',
            'expected_date' => 'date',
            'paid_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
