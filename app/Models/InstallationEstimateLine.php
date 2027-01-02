<?php

namespace App\Models;

use App\Models\Concerns\HasUuidRouteKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InstallationEstimateLine extends Model
{
    use HasUuidRouteKey;

    protected $fillable = [
        'uuid',
        'installation_estimate_package_id',
        'section',
        'sort_order',
        'payload',
        'subtotal',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'subtotal' => 'decimal:2',
            'sort_order' => 'integer',
        ];
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(InstallationEstimatePackage::class, 'installation_estimate_package_id');
    }

    /**
     * @return array<string, mixed>
     */
    public function toEditorArray(): array
    {
        return [
            'uuid' => $this->uuid,
            'section' => $this->section,
            'sort_order' => (int) $this->sort_order,
            'payload' => $this->payload ?? [],
            'subtotal' => (float) $this->subtotal,
        ];
    }
}
