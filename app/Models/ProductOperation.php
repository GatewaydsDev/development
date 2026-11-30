<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductOperation extends Model
{
    public const CREATED = 'created';

    public const UPDATED = 'updated';

    public const REMOVED = 'removed';

    public $timestamps = false;

    protected $fillable = [
        'product_id',
        'product_name',
        'user_id',
        'operation',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
};
