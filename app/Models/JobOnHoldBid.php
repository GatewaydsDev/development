<?php

namespace App\Models;

use App\Models\Concerns\UsesJobBidProcedure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobOnHoldBid extends Model
{
    use UsesJobBidProcedure;

    protected $fillable = [
        'project_control_id',
        'job_code',
        'project_name',
        'customer_company',
        'hold_date',
        'last_contact_date',
        'bid_value',
        'hold_reason',
        'reactivation_notes',
        'next_check_in_date',
        'source_urls',
        'raw_import_payload',
        'last_imported_at',
    ];

    protected function casts(): array
    {
        return [
            'hold_date' => 'date',
            'last_contact_date' => 'date',
            'next_check_in_date' => 'date',
            'bid_value' => 'decimal:2',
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
