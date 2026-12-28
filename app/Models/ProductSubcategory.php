<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class ProductSubcategory extends Model
{
    protected $fillable = [
        'uuid',
        'product_category_id',
        'name',
        'kind',
        'sort_order',
    ];

    protected static function booted(): void
    {
        static::creating(function (ProductSubcategory $subcategory): void {
            $subcategory->uuid ??= (string) Str::uuid();
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'product_category_id');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
