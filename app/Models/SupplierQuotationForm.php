<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Read-only MySQL view for showing, adding, and updating a supplier quotation.
 */
class SupplierQuotationForm extends Model
{
    protected $table = 'supplier_quotation_form';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'expired' => 'boolean',
            'item_count' => 'integer',
            'items' => 'array',
            'revisions' => 'array',
            'openings' => 'array',
        ];
    }
}
