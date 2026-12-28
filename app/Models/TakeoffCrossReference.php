<?php

namespace App\Models;

use App\Models\Concerns\HasUuidRouteKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TakeoffCrossReference extends Model
{
    use HasUuidRouteKey;

    protected $fillable = [
        'uuid',
        'takeoff_id',
        'compared',
        'skipped',
        'checks',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'compared' => 'array',
            'skipped' => 'array',
            'checks' => 'array',
        ];
    }

    public function takeoff(): BelongsTo
    {
        return $this->belongsTo(Takeoff::class);
    }

    public function discrepancies(): HasMany
    {
        return $this->hasMany(TakeoffCrossDiscrepancy::class, 'cross_reference_id')->orderBy('id');
    }
}
