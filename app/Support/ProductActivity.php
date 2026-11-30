<?php

namespace App\Support;

use App\Models\Product;
use App\Models\ProductOperation;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

class ProductActivity
{
    public static function record(Product $product, ?User $user, string $operation): void
    {
        if ($user) {
            $product->forceFill([
                'created_by' => $operation === ProductOperation::CREATED ? $user->id : $product->created_by,
                'updated_by' => $user->id,
            ])->save();
        }

        if (! Schema::hasTable('product_operations')) {
            return;
        }

        ProductOperation::query()->create([
            'product_id' => $product->id,
            'product_name' => (string) ($product->name ?? ''),
            'user_id' => $user?->id,
            'operation' => $operation,
            'created_at' => now(),
        ]);
    }
};
