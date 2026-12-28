<?php

use App\Models\Product;
use App\Support\ProductSecureStore;
use App\Support\ProductSpec;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->cleanColumn('stc_rating', [ProductSpec::class, 'stc']);
        $this->cleanColumn('thickness', [ProductSpec::class, 'thickness']);
        $this->cleanLookup('product_stc_ratings', 'stc_rating_id', [ProductSpec::class, 'stc']);
        $this->cleanLookup('product_thicknesses', 'thickness_id', [ProductSpec::class, 'thickness']);

        if (ProductSecureStore::ready()) {
            Product::query()->orderBy('id')->each(function (Product $product): void {
                ProductSecureStore::save($product);
            });
        }
    }

    public function down(): void
    {
        $this->cleanLookup('product_stc_ratings', 'stc_rating_id', function (mixed $value): ?string {
            $text = trim((string) $value);

            return preg_match('/^STC (\d+)$/', $text, $match) === 1 ? $match[1] : $text;
        });
    }

    /**
     * @param  callable(mixed): ?string  $normalize
     */
    private function cleanColumn(string $column, callable $normalize): void
    {
        if (! Schema::hasColumn('products', $column)) {
            return;
        }

        DB::table('products')
            ->whereNotNull($column)
            ->orderBy('id')
            ->select(['id', $column])
            ->chunkById(200, function ($rows) use ($column, $normalize): void {
                foreach ($rows as $row) {
                    $next = $normalize($row->{$column});

                    if ($next !== $row->{$column}) {
                        DB::table('products')->where('id', $row->id)->update([$column => $next]);
                    }
                }
            });
    }

    /**
     * @param  callable(mixed): ?string  $normalize
     */
    private function cleanLookup(string $table, string $foreignKey, callable $normalize): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn('products', $foreignKey)) {
            return;
        }

        foreach (DB::table($table)->orderBy('id')->get(['id', 'name']) as $row) {
            $next = $normalize($row->name);

            if ($next === null || $next === '') {
                DB::table('products')->where($foreignKey, $row->id)->update([$foreignKey => null]);
                DB::table($table)->where('id', $row->id)->delete();

                continue;
            }

            $keeper = DB::table($table)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($next)])
                ->where('id', '!=', $row->id)
                ->value('id');

            if ($keeper) {
                DB::table('products')->where($foreignKey, $row->id)->update([$foreignKey => $keeper]);
                DB::table($table)->where('id', $row->id)->delete();

                continue;
            }

            if ($next !== $row->name) {
                DB::table($table)->where('id', $row->id)->update(['name' => $next]);
            }
        }
    }
};
