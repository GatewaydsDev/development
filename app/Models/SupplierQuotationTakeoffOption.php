<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Read-only MySQL view of takeoffs that can receive a supplier quotation.
 */
class SupplierQuotationTakeoffOption extends Model
{
    protected $table = 'supplier_quotation_takeoff_options';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'openings' => 'array',
            'used_supplier_ids' => 'array',
            'updated_at' => 'datetime',
        ];
    }
}
