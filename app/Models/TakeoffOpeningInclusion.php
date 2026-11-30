<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TakeoffOpeningInclusion extends Model
{
    public const PENDING = 'pending';

    public const INCLUDED = 'included';

    public const EXCLUDED = 'excluded';

    protected $fillable = [
        'takeoff_id',
        'opening_id',
        'product_id',
        'door_configuration_id',
        'handing',
        'frame_type',
        'door_panel',
        'finish',
        'door_hinge',
        'sound_seal',
        'vision_light',
        'door_threshold',
        'tax_state_id',
        'supplier_quote_id',
        'supplier_quotation_id',
        'supplier_name',
        'unit_price',
        'inclusion',
        'confirmed_at',
        'confirmed_by',
        'notes',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
            'confirmed_at' => 'datetime',
        ];
    }

    public function takeoff(): BelongsTo
    {
        return $this->belongsTo(Takeoff::class);
    }

    public function opening(): BelongsTo
    {
        return $this->belongsTo(TakeoffOpening::class, 'opening_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function doorConfiguration(): BelongsTo
    {
        return $this->belongsTo(DoorConfiguration::class);
    }

    public function taxState(): BelongsTo
    {
        return $this->belongsTo(TaxState::class);
    }

    public function supplierQuote(): BelongsTo
    {
        return $this->belongsTo(TakeoffSupplierQuote::class, 'supplier_quote_id');
    }

    public function supplierQuotation(): BelongsTo
    {
        return $this->belongsTo(SupplierQuotation::class);
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }
}
