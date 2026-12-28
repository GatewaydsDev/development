<?php

namespace App\Models;

use App\Models\Concerns\HasUuidRouteKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TakeoffRfqLine extends Model
{
    use HasUuidRouteKey;

    protected $fillable = [
        'uuid',
        'package_id',
        'takeoff_id',
        'door_numbers',
        'asset_ids',
        'quantity',
        'leaf_quantity',
        'dimensions',
        'material',
        'thickness',
        'fire_rating',
        'hardware',
        'frame',
        'door_type',
        'specialty',
        'drawing_references',
        'specification_references',
        'questions',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'door_numbers' => 'array',
            'asset_ids' => 'array',
            'questions' => 'array',
            'quantity' => 'integer',
            'leaf_quantity' => 'integer',
        ];
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(TakeoffRfqPackage::class, 'package_id');
    }
}
