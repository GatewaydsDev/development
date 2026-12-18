<?php

namespace App\Models;

use App\Models\Concerns\UsesJobBidProcedure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobBidVersion extends Model
{
    use UsesJobBidProcedure;

    protected $fillable = [
        'project_control_id',
        'job_code',
        'version_label',
        'quote_date',
        'quoted_value',
        'pricing_class',
        'is_current',
        'is_additive',
        'scope_notes',
        'source_urls',
        'raw_import_payload',
        'last_imported_at',
    ];

    protected function casts(): array
    {
        return [
            'quote_date' => 'date',
            'quoted_value' => 'decimal:2',
            'is_current' => 'boolean',
            'is_additive' => 'boolean',
            'source_urls' => 'array',
            'raw_import_payload' => 'array',
            'last_imported_at' => 'datetime',
        ];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(ProjectControl::class, 'project_control_id');
    }
}
