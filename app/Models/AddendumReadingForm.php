<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Read-only MySQL view for showing and editing a scan.
 */
class AddendumReadingForm extends Model
{
    protected $table = 'addendum_reading_form';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'keywords' => 'array',
            'findings' => 'array',
            'counts' => 'array',
            'missing' => 'array',
            'page_count' => 'integer',
            'saved_search' => 'array',
            'updated_at' => 'datetime',
        ];
    }
}
