<?php

namespace App\Models;

use App\Models\Concerns\HasUuidRouteKey;
use App\Models\Concerns\UsesSupplierQuotationView;
use App\Models\ContactDirectory\ContactDirectoryContact;
use App\Support\SupplierQuotationOverview;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class SupplierQuotation extends Model
{
    use HasUuidRouteKey;
    use UsesSupplierQuotationView;

    protected $fillable = [
        'uuid',
        'takeoff_id',
        'contact_id',
        'supplier_name',
        'quote_number',
        'revision_label',
        'quote_date',
        'expires_at',
        'storage_path',
        'original_filename',
        'included_scope',
        'exclusions',
        'pricing_notes',
        'email_category',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'quote_date' => 'date',
            'expires_at' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (SupplierQuotation $quotation): void {
            if ($quotation->storage_path) {
                Storage::disk(config('takeoffs.disk'))->delete($quotation->storage_path);
            }
        });
    }

    public function takeoff(): BelongsTo
    {
        return $this->belongsTo(Takeoff::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(ContactDirectoryContact::class, 'contact_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SupplierQuotationItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function openingLines(): HasMany
    {
        return $this->hasMany(SupplierQuotationOpeningLine::class)->orderBy('sort_order')->orderBy('id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(SupplierQuotationRevision::class)->orderBy('sort_order')->orderBy('id');
    }

    public function openings(): BelongsToMany
    {
        return $this->belongsToMany(TakeoffOpening::class, SupplierQuotationOverview::table('supplier_quotation_openings'))
            ->withPivot('decision')
            ->withTimestamps()
            ->orderBy('takeoff_openings.id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function expired(): bool
    {
        return $this->expires_at ? $this->expires_at->startOfDay()->lt(now()->startOfDay()) : false;
    }

    public static function numberPrefix(?int $year = null): string
    {
        return 'GDS-SQ-'.($year ?? (int) now()->year).'-';
    }

    public static function nextNumber(?int $year = null): string
    {
        $year ??= (int) now()->year;
        $prefix = static::numberPrefix($year);
        $latest = static::query()
            ->where('quote_number', 'like', $prefix.'%')
            ->pluck('quote_number')
            ->map(function (mixed $number) use ($prefix): int {
                $suffix = substr((string) $number, strlen($prefix));

                return ctype_digit($suffix) ? (int) $suffix : 0;
            })
            ->max();

        return $prefix.str_pad((string) (($latest ?: 0) + 1), 4, '0', STR_PAD_LEFT);
    }

    public static function isSeriesNumber(?string $number, ?int $year = null): bool
    {
        $number = trim((string) $number);
        $prefix = static::numberPrefix($year);
        $suffix = substr($number, strlen($prefix));

        return $number !== '' && str_starts_with($number, $prefix) && $suffix !== '' && ctype_digit($suffix);
    }

    public static function incrementNumber(string $number): string
    {
        if (! static::isSeriesNumber($number)) {
            return static::nextNumber();
        }

        $prefix = static::numberPrefix();
        $suffix = substr($number, strlen($prefix));

        return $prefix.str_pad((string) ((int) $suffix + 1), 4, '0', STR_PAD_LEFT);
    }
}
