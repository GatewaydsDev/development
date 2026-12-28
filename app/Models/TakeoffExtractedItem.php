<?php

namespace App\Models;

use App\Models\Concerns\HasUuidRouteKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TakeoffExtractedItem extends Model
{
    use HasUuidRouteKey;

    protected $fillable = [
        'uuid',
        'analysis_run_id',
        'takeoff_id',
        'takeoff_document_id',
        'page_number',
        'schedule_row',
        'drawing_number',
        'door_number',
        'asset_id',
        'door_type',
        'frame_type',
        'material',
        'door_material',
        'frame_material',
        'frame_profile',
        'width',
        'opening_width',
        'height',
        'thickness',
        'active_leaf',
        'inactive_leaf',
        'active_leaf_width',
        'inactive_leaf_width',
        'fire_rating',
        'head_detail',
        'jamb_detail',
        'hardware_set',
        'threshold',
        'specification_section',
        'manufacturer',
        'comments',
        'detail_references',
        'specialty',
        'assembly',
        'leaf_count',
        'width_discrepancy',
        'missing_fields',
        'source_text',
        'confidence',
        'field_origins',
        'verification_status',
        'counted',
        'duplicate_of_id',
    ];

    protected function casts(): array
    {
        return [
            'detail_references' => 'array',
            'specialty' => 'array',
            'missing_fields' => 'array',
            'field_origins' => 'array',
            'confidence' => 'float',
            'counted' => 'boolean',
            'width_discrepancy' => 'boolean',
            'leaf_count' => 'integer',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(TakeoffAnalysisRun::class, 'analysis_run_id');
    }

    public function duplicateOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'duplicate_of_id');
    }
}
