<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class ProductCategory extends Model
{
    protected $fillable = [
        'uuid',
        'name',
        'sort_order',
    ];

    protected static function booted(): void
    {
        static::creating(function (ProductCategory $category): void {
            $category->uuid ??= (string) Str::uuid();
        });
    }

    public function subcategories(): HasMany
    {
        return $this->hasMany(ProductSubcategory::class)->orderBy('sort_order')->orderBy('name');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
