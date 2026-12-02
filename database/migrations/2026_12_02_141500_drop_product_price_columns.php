<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->copyIntoStatePrices();

        if (Schema::hasColumn('products', 'tax_state_id')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('tax_state_id');
            });
        }

        $columns = array_values(array_filter(
            ['price', 'markup_percent', 'min_markup_percent', 'tax_rate'],
            fn (string $column): bool => Schema::hasColumn('products', $column),
        ));

        if ($columns !== []) {
            Schema::table('products', function (Blueprint $table) use ($columns): void {
                $table->dropColumn($columns);
            });
        }
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            if (! Schema::hasColumn('products', 'price')) {
                $table->decimal('price', 12, 2)->nullable();
            }

            if (! Schema::hasColumn('products', 'markup_percent')) {
                $table->decimal('markup_percent', 5, 2)->nullable();
            }

            if (! Schema::hasColumn('products', 'min_markup_percent')) {
                $table->decimal('min_markup_percent', 5, 2)->nullable();
            }

            if (! Schema::hasColumn('products', 'tax_rate')) {
                $table->decimal('tax_rate', 6, 3)->nullable();
            }
        });

        if (! Schema::hasColumn('products', 'tax_state_id')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->foreignId('tax_state_id')
                    ->nullable()
                    ->constrained('tax_states')
                    ->nullOnDelete();
            });
        }
    }

    private function copyIntoStatePrices(): void
    {
        if (
            ! Schema::hasTable('product_state_prices')
            || ! Schema::hasColumn('products', 'tax_state_id')
        ) {
            return;
        }

        $hasTaxRate = Schema::hasColumn('products', 'tax_rate')
            && Schema::hasColumn('product_state_prices', 'tax_rate');
        $now = now();

        DB::table('products')
            ->whereNotNull('tax_state_id')
            ->orderBy('id')
            ->select(array_values(array_filter([
                'id',
                'tax_state_id',
                Schema::hasColumn('products', 'price') ? 'price' : null,
                Schema::hasColumn('products', 'markup_percent') ? 'markup_percent' : null,
                Schema::hasColumn('products', 'min_markup_percent') ? 'min_markup_percent' : null,
                $hasTaxRate ? 'tax_rate' : null,
            ])))
            ->chunkById(200, function ($rows) use ($hasTaxRate, $now): void {
                foreach ($rows as $product) {
                    $price = property_exists($product, 'price') ? $product->price : null;
                    $markup = property_exists($product, 'markup_percent') ? $product->markup_percent : null;
                    $minimum = property_exists($product, 'min_markup_percent') ? $product->min_markup_percent : null;
                    $taxRate = $hasTaxRate && property_exists($product, 'tax_rate') ? $product->tax_rate : null;

                    if ($price === null && $markup === null && $minimum === null && $taxRate === null) {
                        continue;
                    }

                    $exists = DB::table('product_state_prices')
                        ->where('product_id', $product->id)
                        ->where('tax_state_id', $product->tax_state_id)
                        ->exists();

                    if ($exists) {
                        continue;
                    }

                    $row = [
                        'product_id' => $product->id,
                        'tax_state_id' => $product->tax_state_id,
                        'price' => $price,
                        'markup_percent' => $markup,
                        'min_markup_percent' => $minimum,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];

                    if ($hasTaxRate) {
                        $row['tax_rate'] = $taxRate;
                    }

                    DB::table('product_state_prices')->insert($row);
                }
            });
    }
};
