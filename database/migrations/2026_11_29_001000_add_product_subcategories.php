<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('DROP VIEW IF EXISTS product_door_overview');
        }

        $assignments = Schema::hasColumn('products', 'product_category_id')
            ? DB::table('products')->whereNotNull('product_category_id')->get(['id', 'product_category_id'])
            : collect();
        $legacy = Schema::hasTable('product_categories')
            ? DB::table('product_categories')->orderBy('sort_order')->orderBy('id')->get()
            : collect();

        if (Schema::hasColumn('products', 'product_category_id')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('product_category_id');
            });
        }

        DB::table('product_categories')->delete();

        if (Schema::hasColumn('product_categories', 'kind')) {
            Schema::table('product_categories', function (Blueprint $table): void {
                $table->dropColumn('kind');
            });
        }

        $now = now();
        $parentIds = [];

        foreach ([
            'Acoustical & SCIF' => 1,
            'Bullet & Forced Entry' => 2,
            'Radio Frequency' => 3,
            'Blast & Pressure' => 4,
            '705 Door & Lock Package' => 5,
        ] as $name => $sortOrder) {
            $parentIds[$name] = (int) DB::table('product_categories')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'name' => $name,
                'sort_order' => $sortOrder,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        Schema::create('product_subcategories', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('product_category_id')
                ->constrained('product_categories')
                ->cascadeOnDelete();
            $table->string('name');
            $table->string('kind');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['product_category_id', 'name'], 'product_subcategory_name_unique');
        });

        $legacyMap = [];
        $extraSort = 50;

        foreach ($legacy as $row) {
            [$parentName, $kind, $sortOrder] = $this->subcategoryPlan($row->name, $row->kind ?? 'door');
            $parentName = $parentIds[$parentName] ?? null ? $parentName : 'Acoustical & SCIF';

            if (! isset($this->knownSubcategories()[$row->name])) {
                $sortOrder = $extraSort;
                $extraSort++;
            }

            $legacyMap[(int) $row->id] = [
                'category_id' => $parentIds[$parentName],
                'subcategory_id' => (int) DB::table('product_subcategories')->insertGetId([
                    'uuid' => (string) Str::uuid(),
                    'product_category_id' => $parentIds[$parentName],
                    'name' => $row->name,
                    'kind' => $kind,
                    'sort_order' => $sortOrder,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]),
            ];
        }

        Schema::table('products', function (Blueprint $table): void {
            $table->foreignId('product_category_id')
                ->nullable()
                ->after('product_type_id')
                ->constrained('product_categories')
                ->nullOnDelete();
            $table->foreignId('product_subcategory_id')
                ->nullable()
                ->after('product_category_id')
                ->constrained('product_subcategories')
                ->nullOnDelete();
        });

        foreach ($assignments as $assignment) {
            $mapped = $legacyMap[(int) $assignment->product_category_id] ?? null;

            if ($mapped === null) {
                continue;
            }

            DB::table('products')->where('id', $assignment->id)->update([
                'product_category_id' => $mapped['category_id'],
                'product_subcategory_id' => $mapped['subcategory_id'],
            ]);
        }

        if (DB::getDriverName() === 'mysql') {
            DB::statement('CREATE VIEW product_door_overview AS '.$this->select(withSubcategory: true));
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('DROP VIEW IF EXISTS product_door_overview');
        }

        $assignments = Schema::hasColumn('products', 'product_subcategory_id')
            ? DB::table('products')->whereNotNull('product_subcategory_id')->get(['id', 'product_subcategory_id'])
            : collect();
        $subcategories = Schema::hasTable('product_subcategories')
            ? DB::table('product_subcategories')->orderBy('sort_order')->orderBy('id')->get()
            : collect();

        if (Schema::hasColumn('products', 'product_subcategory_id')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('product_subcategory_id');
            });
        }

        if (Schema::hasColumn('products', 'product_category_id')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('product_category_id');
            });
        }

        Schema::dropIfExists('product_subcategories');
        DB::table('product_categories')->delete();

        if (! Schema::hasColumn('product_categories', 'kind')) {
            Schema::table('product_categories', function (Blueprint $table): void {
                $table->string('kind')->default('door');
            });
        }

        $now = now();
        $subcategoryToCategory = [];

        foreach ($subcategories as $row) {
            $subcategoryToCategory[(int) $row->id] = (int) DB::table('product_categories')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'name' => $row->name,
                'kind' => $row->kind ?: 'door',
                'sort_order' => $row->sort_order,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if ($subcategories->isEmpty()) {
            foreach ([
                ['Acoustical Hollow Metal Doors', 'door', 1],
                ['Acoustical Wood Veneer Doors', 'door', 2],
                ['SCIF Compliant Hollow Metal Doors', 'door', 3],
                ['SCIF Compliant Wood Veneer Doors', 'door', 4],
                ['Door and Lock All in One Box', 'door', 5],
                ['Acoustical Windows', 'window', 6],
            ] as [$name, $kind, $sortOrder]) {
                DB::table('product_categories')->insert([
                    'uuid' => (string) Str::uuid(),
                    'name' => $name,
                    'kind' => $kind,
                    'sort_order' => $sortOrder,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        Schema::table('products', function (Blueprint $table): void {
            $table->foreignId('product_category_id')
                ->nullable()
                ->after('product_type_id')
                ->constrained('product_categories')
                ->nullOnDelete();
        });

        foreach ($assignments as $assignment) {
            $categoryId = $subcategoryToCategory[(int) $assignment->product_subcategory_id] ?? null;

            if ($categoryId === null) {
                continue;
            }

            DB::table('products')->where('id', $assignment->id)->update([
                'product_category_id' => $categoryId,
            ]);
        }

        if (DB::getDriverName() === 'mysql') {
            DB::statement('CREATE VIEW product_door_overview AS '.$this->select(withSubcategory: false));
        }
    }

    /**
     * @return array{0: string, 1: string, 2: int}
     */
    private function subcategoryPlan(string $name, string $kind): array
    {
        $known = $this->knownSubcategories()[$name] ?? null;

        if ($known !== null) {
            return [$known[0], $known[1] ?: $kind, $known[2]];
        }

        return ['Acoustical & SCIF', $kind !== '' ? $kind : 'door', 50];
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: int}>
     */
    private function knownSubcategories(): array
    {
        return [
            'Acoustical Hollow Metal Doors' => ['Acoustical & SCIF', 'door', 1],
            'Acoustical Wood Veneer Doors' => ['Acoustical & SCIF', 'door', 2],
            'SCIF Compliant Hollow Metal Doors' => ['Acoustical & SCIF', 'door', 3],
            'SCIF Compliant Wood Veneer Doors' => ['Acoustical & SCIF', 'door', 4],
            'Acoustical Windows' => ['Acoustical & SCIF', 'window', 5],
            'Door and Lock All in One Box' => ['705 Door & Lock Package', 'door', 1],
        ];
    }

    private function select(bool $withSubcategory): string
    {
        $subcategoryColumns = $withSubcategory
            ? <<<'SQL'
    p.product_subcategory_id,
    sub.name AS subcategory_name,
    sub.kind AS subcategory_kind,
SQL
            : '';
        $subcategoryJoin = $withSubcategory
            ? 'LEFT JOIN product_subcategories sub ON sub.id = p.product_subcategory_id'
            : '';
        $categoryKind = $withSubcategory ? '' : '    categ.kind AS category_kind,';

        return <<<SQL
SELECT
    p.id,
    p.uuid,
    p.name,
    p.abbreviation,
    p.sku,
    p.kind,
    p.manufacturer_id,
    m.name AS manufacturer_name,
    p.product_type_id,
    p.product_category_id,
    categ.name AS category_name,
{$categoryKind}
{$subcategoryColumns}
    p.stc_rating,
    p.ada,
    p.fire_label,
    p.thickness,
    p.description,
    p.notes,
    {$this->jsonList("JSON_OBJECT('id', c.id, 'name', c.name)", 'product_door_configuration pc INNER JOIN door_configurations c ON c.id = pc.door_configuration_id', 'pc.product_id = p.id', 'c.name', 'configuration_rows')} AS configurations,
    {$this->jsonList("JSON_OBJECT('id', f.id, 'name', f.name)", 'product_door_frame pf INNER JOIN door_frames f ON f.id = pf.door_frame_id', 'pf.product_id = p.id', 'f.name', 'frame_rows')} AS frames,
    {$this->jsonList("JSON_OBJECT('id', panel.id, 'name', panel.name)", 'product_door_panel pp INNER JOIN door_panels panel ON panel.id = pp.door_panel_id', 'pp.product_id = p.id', 'panel.name', 'panel_rows')} AS panels,
    {$this->jsonList("JSON_OBJECT('id', finish.id, 'name', finish.name)", 'product_door_finish pfin INNER JOIN door_finishes finish ON finish.id = pfin.door_finish_id', 'pfin.product_id = p.id', 'finish.name', 'finish_rows')} AS finishes,
    {$this->jsonList("JSON_OBJECT('id', hinge.id, 'name', hinge.name)", 'product_door_hinge ph INNER JOIN door_hinges hinge ON hinge.id = ph.door_hinge_id', 'ph.product_id = p.id', 'hinge.name', 'hinge_rows')} AS hinges,
    {$this->jsonList("JSON_OBJECT('id', seal.id, 'name', seal.name)", 'product_door_sound_seal ps INNER JOIN door_sound_seals seal ON seal.id = ps.door_sound_seal_id', 'ps.product_id = p.id', 'seal.name', 'sound_seal_rows')} AS sound_seals,
    {$this->jsonList("JSON_OBJECT('id', light.id, 'name', light.name)", 'product_door_vision_light pv INNER JOIN door_vision_lights light ON light.id = pv.door_vision_light_id', 'pv.product_id = p.id', 'light.name', 'vision_light_rows')} AS vision_lights,
    {$this->jsonList("JSON_OBJECT('id', threshold.id, 'name', threshold.name)", 'product_door_threshold pt INNER JOIN door_thresholds threshold ON threshold.id = pt.door_threshold_id', 'pt.product_id = p.id', 'threshold.name', 'threshold_rows')} AS thresholds,
    {$this->jsonList("JSON_OBJECT('id', handing.id, 'name', handing.name)", 'product_door_handing phd INNER JOIN door_handings handing ON handing.id = phd.door_handing_id', 'phd.product_id = p.id', 'handing.name', 'handing_rows')} AS handings,
    {$this->jsonList("JSON_OBJECT('id', construction.id, 'name', construction.name)", 'product_door_construction pcon INNER JOIN door_constructions construction ON construction.id = pcon.door_construction_id', 'pcon.product_id = p.id', 'construction.name', 'construction_rows')} AS constructions
FROM products p
LEFT JOIN manufacturers m ON m.id = p.manufacturer_id
LEFT JOIN product_categories categ ON categ.id = p.product_category_id
{$subcategoryJoin}
SQL;
    }

    private function jsonList(string $value, string $from, string $where, string $order, string $alias): string
    {
        return <<<SQL
COALESCE((
    SELECT JSON_ARRAYAGG(item)
    FROM (
        SELECT {$value} AS item
        FROM {$from}
        WHERE {$where}
        ORDER BY {$order}
    ) {$alias}
), JSON_ARRAY())
SQL;
    }
};
