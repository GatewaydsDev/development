<?php

namespace App\Models;

use App\Models\Concerns\HasUuidRouteKey;
use App\Models\Concerns\UsesScannerView;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AddendumQuotationLink extends Model
{
    use HasUuidRouteKey;
    use UsesScannerView;

    protected $fillable = [
        'supplier_quotation_id',
        'addendum_reading_id',
        'kind',
        'page',
        'location',
        'keyword',
        'matched',
        'excerpt',
        'user_id',
    ];

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(SupplierQuotation::class, 'supplier_quotation_id');
    }

    public function reading(): BelongsTo
    {
        return $this->belongsTo(AddendumReading::class, 'addendum_reading_id');
    }
}
