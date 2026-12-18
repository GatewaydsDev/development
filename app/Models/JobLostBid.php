<?php

namespace App\Models;

use App\Models\Concerns\UsesJobBidProcedure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobLostBid extends Model
{
    use UsesJobBidProcedure;

    protected $fillable = [
        'project_control_id',
        'job_code',
        'project_name',
        'customer_company',
        'closed_date',
        'bid_value',
        'supplier_cost',
        'loss_reason',
        'competitor_info',
        'lessons_learned',
        'source_urls',
        'raw_import_payload',
        'last_imported_at',
    ];

    protected function casts(): array
    {
        return [
            'closed_date' => 'date',
            'bid_value' => 'decimal:2',
            'supplier_cost' => 'decimal:2',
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
