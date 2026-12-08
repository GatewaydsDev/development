<?php

namespace App\Models;

use App\Models\Concerns\HasUuidRouteKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeadDetail extends Model
{
    use HasUuidRouteKey;

    public const FINAL_BID_EMAIL = 'Final bid email';

    protected $fillable = [
        'lead_id',
        'label',
        'value',
        'position',
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public static function isEmailLabel(string $label): bool
    {
        return str_contains(mb_strtolower(trim($label)), 'email');
    }
}
