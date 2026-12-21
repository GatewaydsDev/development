<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectCostItem extends Model
{
    public const CATEGORIES = [
        'material',
        'freight_handling',
        'labor_burden',
        'other_direct',
        'contingency',
    ];

    protected $fillable = [
        'project_id',
        'cost_category',
        'description',
        'amount',
        'vendor_company_id',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function vendorCompany(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'vendor_company_id');
    }
}
