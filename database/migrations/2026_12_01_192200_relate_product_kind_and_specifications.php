<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Text columns on products that become a foreign key to a lookup table.
     * Each product stores one id. Many products can share the same lookup row.
     *
     * @var array<string, array{table: string, values: list<string>}>
     */
    private array $lookups = [
        'kind' => [
            'table' => 'product_kinds',
            'values' => ['door', 'window', 'part'],
        ],
        'stc_rating' => [
            'table' => 'product_stc_ratings',
            'values' => ['30', '35', '40', '45', '50', '55'],
        ],
        'fire_label' => [
            'table' => 'product_fire_labels',
            'values' => ['20 min', '45 min', '60 min', '90 min', '180 min'],
        ],
        'thickness' => [
            'table' => 'product_thicknesses',
            'values' => ['1 3/8"', '1 3/4"', '2"', '2 1/4"'],
        ],
    ];

    public function up(): void
    {
        foreach ($this->lookups as $column => $lookup) {
            $this->createLookup($lookup['table'], $lookup['values']);

            if (! Schema::hasColumn('products', $column.'_id')) {
                Schema::table('products', function (Blueprint $table) use ($lookup, $column): void {
                    $table->foreignId($column.'_id')
                        ->nullable()
                        ->constrained($lookup['table'])
                        ->nullOnDelete();
                });
            }
        }

        if (Schema::hasColumn('products', 'kind')) {
            $this->backfill();
        }

        $this->rewriteViews(toForeignKey: true);

        $textColumns = array_values(array_filter(
            array_keys($this->lookups),
            fn (string $column): bool => Schema::hasColumn('products', $column),
        ));

        if ($textColumns !== []) {
            Schema::table('products', function (Blueprint $table) use ($textColumns): void {
                $table->dropColumn($textColumns);
            });
        }
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            foreach (array_keys($this->lookups) as $column) {
                if (! Schema::hasColumn('products', $column)) {
                    $table->string($column)->nullable();
                }
            }
        });

        foreach ($this->lookups as $column => $lookup) {
            if (! Schema::hasColumn('products', $column.'_id') || ! Schema::hasTable($lookup['table'])) {
                continue;
            }

            foreach (DB::table($lookup['table'])->get(['id', 'name']) as $row) {
                DB::table('products')
                    ->where($column.'_id', $row->id)
                    ->update([$column => $row->name]);
            }
        }

        $this->rewriteViews(toForeignKey: false);

        foreach ($this->lookups as $column => $lookup) {
            if (Schema::hasColumn('products', $column.'_id')) {
                Schema::table('products', function (Blueprint $table) use ($column): void {
                    $table->dropConstrainedForeignId($column.'_id');
                });
            }

            Schema::dropIfExists($lookup['table']);
        }
    }

    /**
     * @param  list<string>  $names
     */
    private function createLookup(string $table, array $names): void
    {
        if (! Schema::hasTable($table)) {
            Schema::create($table, function (Blueprint $table): void {
                $table->id();
                $table->string('name')->unique();
            });
        }

        foreach ($names as $name) {
            $this->lookupId($table, $name);
        }
    }

    private function backfill(): void
    {
        DB::table('products')
            ->orderBy('id')
            ->select(['id', 'kind', 'stc_rating', 'fire_label', 'thickness'])
            ->chunkById(200, function ($rows): void {
                foreach ($rows as $row) {
                    $kind = trim((string) ($row->kind ?? ''));

                    DB::table('products')->where('id', $row->id)->update([
                        'kind_id' => $this->lookupId('product_kinds', $kind !== '' ? $kind : 'part'),
                        'stc_rating_id' => $this->nullableLookupId('product_stc_ratings', $row->stc_rating ?? null),
                        'fire_label_id' => $this->nullableLookupId('product_fire_labels', $row->fire_label ?? null),
                        'thickness_id' => $this->nullableLookupId('product_thicknesses', $row->thickness ?? null),
                    ]);
                }
            });
    }

    private function nullableLookupId(string $table, mixed $name): ?int
    {
        $name = trim((string) $name);

        return $name === '' ? null : $this->lookupId($table, $name);
    }

    private function lookupId(string $table, string $name): int
    {
        $name = trim($name);
        $id = DB::table($table)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->value('id');

        if ($id) {
            return (int) $id;
        }

        return (int) DB::table($table)->insertGetId(['name' => $name]);
    }

    private function rewriteViews(bool $toForeignKey): void
    {
        if (Schema::getConnection()->getDriverName() !== 'mysql') {
            return;
        }

        $views = DB::select(
            'SELECT TABLE_NAME AS name FROM information_schema.VIEWS WHERE TABLE_SCHEMA = ?',
            [DB::getDatabaseName()],
        );

        foreach ($views as $view) {
            $name = (string) $view->name;

            if (! preg_match('/^[A-Za-z0-9_]+$/', $name)) {
                continue;
            }

            $row = DB::selectOne('SHOW CREATE VIEW `'.$name.'`');
            $sql = (string) (array_values((array) $row)[1] ?? '');
            $updated = $toForeignKey
                ? $this->pointViewAtLookups($sql)
                : $this->pointViewAtText($sql);

            if ($updated === $sql) {
                continue;
            }

            $updated = preg_replace('/DEFINER=`[^`]+`@`[^`]+`\s*/', '', $updated, 1) ?? $updated;
            $updated = preg_replace('/^CREATE\s+/i', 'CREATE OR REPLACE ', $updated, 1) ?? $updated;

            DB::unprepared($updated);
        }
    }

    private function pointViewAtLookups(string $sql): string
    {
        foreach ($this->productAliases($sql) as $alias) {
            foreach ($this->lookups as $column => $lookup) {
                $reference = '`'.$alias.'`.`'.$column.'`';

                if (! str_contains($sql, $reference)) {
                    continue;
                }

                $sql = str_replace(
                    $reference,
                    '(select `name` from `'.$lookup['table'].'` where `id` = `'.$alias.'`.`'.$column.'_id`)',
                    $sql,
                );
            }
        }

        return $sql;
    }

    private function pointViewAtText(string $sql): string
    {
        foreach ($this->productAliases($sql) as $alias) {
            foreach ($this->lookups as $column => $lookup) {
                $pattern = '/\(\s*select\s+`name`\s+from\s+`'.preg_quote($lookup['table'], '/').'`\s+where\s+\(?\s*`id`\s*=\s*`'.preg_quote($alias, '/').'`\.`'.preg_quote($column, '/').'_id`\s*\)?\s*\)/i';
                $sql = preg_replace($pattern, '`'.$alias.'`.`'.$column.'`', $sql) ?? $sql;
            }
        }

        return $sql;
    }

    /**
     * @return list<string>
     */
    private function productAliases(string $sql): array
    {
        preg_match_all('/`products`(?:\s+AS)?\s+`([A-Za-z0-9_]+)`/i', $sql, $matches);

        return array_values(array_unique($matches[1] ?? []));
    }
};
