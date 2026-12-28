<?php

namespace App\Models;

use App\Models\Concerns\HasUuidRouteKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TakeoffAnalysisRun extends Model
{
    use HasUuidRouteKey;

    protected $fillable = [
        'uuid',
        'takeoff_id',
        'takeoff_document_id',
        'status',
        'mode',
        'pages_total',
        'pages_done',
        'error',
        'summary',
        'verified_at',
        'verified_by',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'summary' => 'array',
            'verified_at' => 'datetime',
        ];
    }

    public function takeoff(): BelongsTo
    {
        return $this->belongsTo(Takeoff::class);
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(TakeoffDocument::class, 'takeoff_document_id');
    }

    public function pages(): HasMany
    {
        return $this->hasMany(TakeoffDocumentPage::class, 'analysis_run_id')->orderBy('page_number');
    }

    public function items(): HasMany
    {
        return $this->hasMany(TakeoffExtractedItem::class, 'analysis_run_id')->orderBy('page_number')->orderBy('id');
    }
}
