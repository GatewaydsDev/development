<?php

namespace App\Models;

use App\Models\Concerns\HasUuidRouteKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TakeoffCrossDiscrepancy extends Model
{
    use HasUuidRouteKey;

    protected $fillable = [
        'uuid',
        'cross_reference_id',
        'takeoff_id',
        'door_number',
        'check',
        'kind',
        'drawing_reference',
        'page_number',
        'document_a_id',
        'document_b_id',
        'source_a',
        'source_b',
        'description',
        'severity',
        'recommended_action',
        'verification_status',
        'resolution_status',
        'resolution_note',
        'resolved_by',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'source_a' => 'array',
            'source_b' => 'array',
            'resolved_at' => 'datetime',
        ];
    }

    public function crossReference(): BelongsTo
    {
        return $this->belongsTo(TakeoffCrossReference::class, 'cross_reference_id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
