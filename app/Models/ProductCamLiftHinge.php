<?php

namespace App\Models;

use App\Models\Concerns\ResolvesLookupName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductCamLiftHinge extends Model
{
    use ResolvesLookupName;

    public $timestamps = false;

    protected $fillable = [
        'name',
    ];

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'cam_lift_hinge_id');
    }
}
