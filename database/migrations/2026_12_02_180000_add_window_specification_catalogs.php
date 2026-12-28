<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('product_weights')) {
            Schema::create('product_weights', function (Blueprint $table): void {
                $table->id();
                $table->string('name')->unique();
            });
        }

        if (! Schema::hasTable('product_class_types')) {
            Schema::create('product_class_types', function (Blueprint $table): void {
                $table->id();
                $table->string('name')->unique();
            });
        }

        $this->pivot('product_window_stc', 'product_stc_rating_id', 'product_stc_ratings');
        $this->pivot('product_window_thickness', 'product_thickness_id', 'product_thicknesses');
        $this->pivot('product_window_weight', 'product_weight_id', 'product_weights');
        $this->pivot('product_window_class_type', 'product_class_type_id', 'product_class_types');
        $this->copyExistingWindowValues();
    }

    public function down(): void
    {
        Schema::dropIfExists('product_window_class_type');
        Schema::dropIfExists('product_window_weight');
        Schema::dropIfExists('product_window_thickness');
        Schema::dropIfExists('product_window_stc');
        Schema::dropIfExists('product_class_types');
        Schema::dropIfExists('product_weights');
    }

    private function pivot(string $table, string $foreign, string $related): void
    {
        if (! Schema::hasTable($related)) {
            return;
        }

        if (! Schema::hasTable($table)) {
            Schema::create($table, function (Blueprint $blueprint) use ($foreign, $related): void {
                $blueprint->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $blueprint->foreignId($foreign)->constrained($related)->cascadeOnDelete();
            });
        }

        $this->uniquePair($table, $foreign);
    }

    private function uniquePair(string $table, string $foreign): void
    {
        $indexed = collect(Schema::getIndexes($table))->contains(
            fn (array $index): bool => ($index['unique'] ?? false)
                && in_array('product_id', $index['columns'], true)
                && in_array($foreign, $index['columns'], true),
        );

        if ($indexed) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($table, $foreign): void {
            $blueprint->unique(['product_id', $foreign], substr($table, 0, 40).'_pair_unique');
        });
    }

    private function copyExistingWindowValues(): void
    {
        if (! Schema::hasTable('product_kinds') || ! Schema::hasColumn('products', 'kind_id')) {
            return;
        }

        $kindId = DB::table('product_kinds')->where('name', 'window')->value('id');

        if (! $kindId) {
            return;
        }

        $windows = DB::table('products')
            ->where('kind_id', $kindId)
            ->get(['id', 'stc_rating_id', 'thickness_id', 'weight']);

        foreach ($windows as $window) {
            $this->attach('product_window_stc', 'product_stc_rating_id', (int) $window->id, $window->stc_rating_id);
            $this->attach('product_window_thickness', 'product_thickness_id', (int) $window->id, $window->thickness_id);
            $this->attach('product_window_weight', 'product_weight_id', (int) $window->id, $this->weightId($window->weight));
        }
    }

    private function attach(string $table, string $foreign, int $productId, mixed $relatedId): void
    {
        if (! $relatedId || ! Schema::hasTable($table)) {
            return;
        }

        $exists = DB::table($table)
            ->where('product_id', $productId)
            ->where($foreign, $relatedId)
            ->exists();

        if ($exists) {
            return;
        }

        DB::table($table)->insert([
            'product_id' => $productId,
            $foreign => $relatedId,
        ]);
    }

    private function weightId(mixed $weight): ?int
    {
        if ($weight === null || $weight === '') {
            return null;
        }

        $name = rtrim(rtrim(number_format((float) $weight, 2, '.', ''), '0'), '.');

        if ($name === '') {
            return null;
        }

        $existing = DB::table('product_weights')->where('name', $name)->value('id');

        if ($existing) {
            return (int) $existing;
        }

        return (int) DB::table('product_weights')->insertGetId(['name' => $name]);
    }
};
