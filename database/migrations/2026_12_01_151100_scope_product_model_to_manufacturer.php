<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if ($this->hasForeign('products', 'product_model_id')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->dropForeign(['product_model_id']);
            });
        }

        if (Schema::hasIndex('products', ['product_model_id'], 'unique')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->dropUnique(['product_model_id']);
            });
        }

        if (! Schema::hasIndex('products', ['product_model_id'])) {
            Schema::table('products', function (Blueprint $table): void {
                $table->index('product_model_id');
            });
        }

        if (! $this->hasForeign('products', 'product_model_id')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->foreign('product_model_id')
                    ->references('id')
                    ->on('product_models')
                    ->nullOnDelete();
            });
        }

        if (Schema::hasIndex('products', ['name'], 'unique')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->dropUnique(['name']);
            });
        }

        if (! Schema::hasIndex('products', 'products_category_model_unique')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->unique(
                    ['product_category_id', 'product_subcategory_id', 'manufacturer_id', 'name'],
                    'products_category_model_unique',
                );
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('products', 'products_category_model_unique')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->dropUnique('products_category_model_unique');
            });
        }

        if ($this->hasForeign('products', 'product_model_id')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->dropForeign(['product_model_id']);
            });
        }

        if (Schema::hasIndex('products', ['product_model_id']) && ! Schema::hasIndex('products', ['product_model_id'], 'unique')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->dropIndex(['product_model_id']);
            });
        }

        if (! Schema::hasIndex('products', ['product_model_id'], 'unique')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->unique('product_model_id');
            });
        }

        if (! $this->hasForeign('products', 'product_model_id')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->foreign('product_model_id')
                    ->references('id')
                    ->on('product_models')
                    ->nullOnDelete();
            });
        }

        if (! Schema::hasIndex('products', ['name'], 'unique')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->unique('name');
            });
        }
    }

    private function hasForeign(string $table, string $column): bool
    {
        foreach (Schema::getForeignKeys($table) as $key) {
            if (($key['columns'] ?? []) === [$column]) {
                return true;
            }
        }

        return false;
    }
};
