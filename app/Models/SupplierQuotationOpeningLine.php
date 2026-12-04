<?php

namespace App\Models;

use App\Models\Concerns\UsesSupplierQuotationView;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierQuotationOpeningLine extends Model
{
    use UsesSupplierQuotationView;

    protected $fillable = [
        'supplier_quotation_id',
        'takeoff_opening_id',
        'product_id',
        'service_id',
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

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(SupplierQuotation::class, 'supplier_quotation_id');
    }

    public function opening(): BelongsTo
    {
        return $this->belongsTo(TakeoffOpening::class, 'takeoff_opening_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * @return array{opening_id: int, product_id: ?int, service_id: ?int, product_name: ?string, service_name: ?string, unit_price: string, notes: ?string}
     */
    public function linePayload(): array
    {
        return [
            'opening_id' => (int) $this->takeoff_opening_id,
            'product_id' => $this->product_id ? (int) $this->product_id : null,
            'service_id' => $this->service_id ? (int) $this->service_id : null,
            'product_name' => $this->product?->name,
            'service_name' => $this->service?->name,
            'unit_price' => $this->unit_price !== null ? (string) $this->unit_price : '',
            'notes' => $this->notes,
        ];
    }

    /**
     * @param  list<int>  $quotationIds
     * @return array<int, list<array{opening_id: int, product_id: ?int, service_id: ?int, product_name: ?string, service_name: ?string, unit_price: string, notes: ?string}>>
     */
    public static function groupedFor(array $quotationIds): array
    {
        if ($quotationIds === []) {
            return [];
        }

        return self::query()
            ->with(['product:id,name', 'service:id,name'])
            ->whereIn('supplier_quotation_id', $quotationIds)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (self $line): int => (int) $line->supplier_quotation_id)
            ->map(fn ($rows) => $rows->map(fn (self $line): array => $line->linePayload())->values()->all())
            ->all();
    }
}
