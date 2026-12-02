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
    ];

    public function url(): string
    {
        return asset('storage/'.ltrim($this->path, '/'));
    }
}
