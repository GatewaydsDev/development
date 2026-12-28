<?php

namespace App\Models;

use App\Models\Concerns\HasUuidRouteKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class ProjectClientPhoto extends Model
{
    use HasUuidRouteKey;

    protected $fillable = [
        'project_id',
        'user_id',
        'path',
        'original_name',
        'mime_type',
        'size',
        'caption',
        'client_visible',
        'is_draft',
    ];

    protected function casts(): array
    {
        return [
            'client_visible' => 'boolean',
            'is_draft' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (ProjectClientPhoto $photo): void {
            Storage::disk('local')->delete($photo->path);
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
