<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TakeoffSupplierQuoteItem extends Model
{
    protected $fillable = [
        'takeoff_supplier_quote_id',
        'product_id',
        'unit_price',
        'notes',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
        ];
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(TakeoffSupplierQuote::class, 'takeoff_supplier_quote_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
