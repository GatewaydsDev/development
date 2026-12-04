<?php

namespace App\Models;

use App\Models\Concerns\UsesSupplierQuotationView;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierQuotationRevision extends Model
{
    use UsesSupplierQuotationView;

    protected $fillable = [
        'supplier_quotation_id',
        'label',
        'notes',
        'revised_by',
        'revised_on',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'revised_on' => 'date',
        ];
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(SupplierQuotation::class, 'supplier_quotation_id');
    }
}
