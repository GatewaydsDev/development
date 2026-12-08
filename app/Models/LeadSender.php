<?php

namespace App\Models;

use App\Models\Concerns\HasUuidRouteKey;
use App\Models\Concerns\UsesLeadView;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LeadSender extends Model
{
    use HasUuidRouteKey;
    use UsesLeadView;

    protected $fillable = [
        'name',
    ];

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }
}
