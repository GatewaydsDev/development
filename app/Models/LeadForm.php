<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Read-only MySQL view for one lead, with the person who recorded it and the project.
 */
class LeadForm extends Model
{
    protected $table = 'lead_form';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'received_on' => 'date',
            'project_id' => 'integer',
            'reminders' => 'array',
            'details' => 'array',
            'request_items' => 'array',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }
}
