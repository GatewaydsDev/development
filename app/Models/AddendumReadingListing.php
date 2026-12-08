<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Read-only MySQL view for the scanner list.
 */
class AddendumReadingListing extends Model
{
    protected $table = 'addendum_reading_listing';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'keywords' => 'array',
            'page_count' => 'integer',
            'match_count' => 'integer',
            'missing_count' => 'integer',
            'updated_at' => 'datetime',
        ];
    }
}
