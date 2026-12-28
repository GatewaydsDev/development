<?php

namespace App\Models;

use App\Models\Concerns\HasUuidRouteKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OshaSectionPresentation extends Model
{
    use HasUuidRouteKey;

    protected $fillable = [
        'osha_section_id',
        'user_id',
        'presented_on',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'presented_on' => 'date',
        ];
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(OshaSection::class, 'osha_section_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
