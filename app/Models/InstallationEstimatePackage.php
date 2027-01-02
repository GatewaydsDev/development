<?php

namespace App\Models;

use App\Models\Concerns\HasUuidRouteKey;
use App\Support\InstallationEstimateCalculator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InstallationEstimatePackage extends Model
{
    use HasUuidRouteKey;

    protected $fillable = [
        'uuid',
        'project_id',
        'name',
        'status',
        'notes',
        'contingency_enabled',
        'contingency_percent',
        'overhead_enabled',
        'overhead_percent',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'contingency_enabled' => 'boolean',
            'overhead_enabled' => 'boolean',
            'contingency_percent' => 'decimal:2',
            'overhead_percent' => 'decimal:2',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InstallationEstimateLine::class)->orderBy('sort_order')->orderBy('id');
    }

    public function laborLines(): HasMany
    {
        return $this->lines()->where('section', 'labor');
    }

    public function equipmentLines(): HasMany
    {
        return $this->lines()->where('section', 'equipment');
    }

    public function openingPrepLines(): HasMany
    {
        return $this->lines()->where('section', 'opening_prep');
    }

    public function hardwareLines(): HasMany
    {
        return $this->lines()->where('section', 'hardware');
    }

    /**
     * @return array<string, mixed>
     */
    public function toEditorArray(): array
    {
        $this->loadMissing('lines');

        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'status' => $this->status,
            'status_label' => InstallationEstimateCalculator::statusLabel((string) $this->status),
            'notes' => $this->notes,
            'contingency_enabled' => (bool) $this->contingency_enabled,
            'contingency_percent' => (float) $this->contingency_percent,
            'overhead_enabled' => (bool) $this->overhead_enabled,
            'overhead_percent' => (float) $this->overhead_percent,
            'lines' => $this->lines->map(fn (InstallationEstimateLine $line): array => $line->toEditorArray())->values()->all(),
            'totals' => InstallationEstimateCalculator::packageTotals($this),
        ];
    }
}
