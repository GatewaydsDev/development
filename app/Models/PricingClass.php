<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PricingClass extends Model
{
    public const DEFAULTS = [
        ['slug' => 'supply_only', 'name' => 'Supply Only'],
        ['slug' => 'supply_only_budgetary', 'name' => 'Supply Only – Budgetary'],
        ['slug' => 'supply_installation', 'name' => 'Supply + Installation'],
        ['slug' => 'high_risk_specialty', 'name' => 'High-Risk Specialty'],
    ];

    protected $fillable = [
        'slug',
        'name',
    ];

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }
}
