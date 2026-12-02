<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductCatalogImage extends Model
{
    protected $fillable = [
        'product_category_id',
        'product_subcategory_id',
        'manufacturer_id',
        'path',
        'preview_path',
    ];

    public function url(): string
    {
        return asset('storage/'.ltrim((string) $this->path, '/'));
    }

    public function previewUrl(): string
    {
        $path = $this->preview_path ?: $this->path;

        return asset('storage/'.ltrim((string) $path, '/'));
    }
}
