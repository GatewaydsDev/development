<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Read-only MySQL view for the lead list.
 */
class LeadListing extends Model
{
    protected $table = 'lead_listing';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'received_on' => 'date',
            'project_id' => 'integer',
            'approved' => 'array',
            'introduction_sent_at' => 'datetime',
            'follow_up_sent_at' => 'datetime',
        ];
    }
}
