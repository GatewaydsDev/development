<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectReference extends Model
{
    public const TYPES = [
        'email_thread',
        'quote_pdf',
        'drawing',
        'addendum',
        'other',
    ];

    protected $fillable = [
        'project_id',
        'reference_type',
        'label',
        'url_or_path',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
