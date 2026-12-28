<?php

namespace App\Models;

use App\Models\Concerns\HasUuidRouteKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TakeoffRfqPackage extends Model
{
    use HasUuidRouteKey;

    protected $fillable = [
        'uuid',
        'takeoff_id',
        'package_key',
        'title',
        'questions',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'questions' => 'array',
        ];
    }

    public function takeoff(): BelongsTo
    {
        return $this->belongsTo(Takeoff::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(TakeoffRfqLine::class, 'package_id')->orderBy('sort_order')->orderBy('id');
    }
}
