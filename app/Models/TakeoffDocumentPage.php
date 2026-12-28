<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TakeoffDocumentPage extends Model
{
    protected $fillable = [
        'analysis_run_id',
        'takeoff_document_id',
        'page_number',
        'drawing_number',
        'sheet_title',
        'revision_label',
        'project_name',
        'text_layer',
        'scanned',
        'ocr_applied',
        'image_path',
        'layout_path',
        'kinds',
        'review_note',
    ];

    protected function casts(): array
    {
        return [
            'text_layer' => 'boolean',
            'scanned' => 'boolean',
            'ocr_applied' => 'boolean',
            'kinds' => 'array',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(TakeoffAnalysisRun::class, 'analysis_run_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(TakeoffDocument::class, 'takeoff_document_id');
    }
}
