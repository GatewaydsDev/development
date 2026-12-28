<?php

namespace App\Support;

use App\Models\DoorConfiguration;
use App\Models\DoorConstruction;
use App\Models\DoorFinish;
use App\Models\DoorFrame;
use App\Models\DoorHanding;
use App\Models\DoorHinge;
use App\Models\DoorPanel;
use App\Models\DoorSoundSeal;
use App\Models\DoorThreshold;
use App\Models\DoorVisionLight;
use App\Models\Manufacturer;
use App\Models\Product;
use App\Models\ProductCamLiftHinge;
use App\Models\ProductCategory;
use App\Models\ProductFireLabel;
use App\Models\ProductKind;
use App\Models\ProductModel;
use App\Models\ProductOperation;
use App\Models\ProductSciStandard;
use App\Models\ProductStatePrice;
use App\Models\ProductStcRating;
use App\Models\ProductSubcategory;
use App\Models\ProductThickness;
use App\Models\ProductType;
use App\Models\TaxState;
use App\Models\User;
use App\Models\WindowGlassType;
use App\Models\WindowGlazingType;
use App\Models\WindowSeal;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class ProductViews
{
    private static bool $sourceResolved = false;

    private static ?string $sourceName = null;

    public static function ready(): bool
    {
        return self::source() !== null;
    }

    private static function source(): ?string
    {
        if (self::$sourceResolved) {
            return self::$sourceName;
        }

        self::$sourceResolved = true;

        if (DB::getDriverName() !== 'mysql') {
            return null;
        }

        foreach (['product_door_overview', 'product_secure_overview'] as $name) {
            $found = DB::select(
                'select table_name from information_schema.views where table_schema = ? and table_name = ? limit 1',
                [DB::getDatabaseName(), $name],
            );

            if ($found !== []) {
                return self::$sourceName = $name;
            }
        }

        return null;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array<string, mixed>>
     */
    public static function forProducts(array $ids): array
    {
        if ($ids === [] || ! self::ready()) {
            return [];
        }

        $source = self::source();

        if ($source === null) {
            return [];
        }

        return DB::table($source)
            ->whereIn('id', $ids)
            ->get()
            ->mapWithKeys(fn (object $row): array => [(int) $row->id => self::row($row)])
            ->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function find(int $id): ?array
    {
        if (! self::ready()) {
            return null;
        }

        $source = self::source();

        if ($source === null) {
            return null;
        }

        $row = DB::table($source)->where('id', $id)->first();

        return $row ? self::row($row) : null;
    }

    /**
     * @return array<string, mixed>
     */
    private static function row(object $row): array
    {
        return [
            'id' => (int) $row->id,
            'kind' => $row->kind ?? null,
            'manufacturer_name' => $row->manufacturer_name ?? null,
            'type_name' => $row->type_name ?? null,
            'category_name' => $row->category_name ?? null,
            'subcategory_name' => $row->subcategory_name ?? null,
            'subcategory_kind' => $row->subcategory_kind ?? null,
            'model_name' => $row->model_name ?? null,
            'sci_standard' => $row->sci_standard ?? null,
            'cam_lift_hinge' => $row->cam_lift_hinge ?? null,
            'stc_rating' => $row->stc_rating ?? null,
            'ada' => $row->ada === null ? null : (bool) $row->ada,
            'fire_label' => $row->fire_label ?? null,
            'thickness' => $row->thickness ?? null,
            'sku' => $row->sku ?? null,
            'abbreviation' => $row->abbreviation ?? null,
            'glass_type' => self::namedPair($row->glass_type_id ?? null, $row->glass_type_name ?? null),
            'glazing_type' => self::namedPair($row->glazing_type_id ?? null, $row->glazing_type_name ?? null),
            'seal' => self::namedPair($row->seal_id ?? null, $row->seal_name ?? null),
            'configurations' => self::names($row->configurations),
            'frames' => self::names($row->frames),
            'panels' => self::names($row->panels),
            'finishes' => self::names($row->finishes),
            'hinges' => self::names($row->hinges),
            'sound_seals' => self::names($row->sound_seals),
            'vision_lights' => self::names($row->vision_lights),
            'thresholds' => self::names($row->thresholds),
            'handings' => self::names($row->handings),
            'constructions' => self::names($row->constructions),
            'parts' => self::parts($row->parts ?? null),
            'doors' => self::parts($row->doors ?? null),
            'state_prices' => self::statePrices($row->state_prices ?? null),
            'operations' => self::operations($row->operations ?? null),
            'created_by_name' => $row->created_by_name ?? null,
            'updated_by_name' => $row->updated_by_name ?? null,
            'created_on' => $row->created_on ?? null,
            'updated_on' => $row->updated_on ?? null,
        ];
    }

    /**
     * Fill a product from one view row so the page does not query each relation.
     *
     * @param  array<string, mixed>  $row
     */
    public static function hydrate(Product $product, array $row): void
    {
        self::namedRelation($product, 'productKind', ProductKind::class, $row['kind'] ?? null, $product->kind_id);
        self::namedRelation($product, 'productSciStandard', ProductSciStandard::class, $row['sci_standard'] ?? null, $product->sci_standard_id);
        self::namedRelation($product, 'productCamLiftHinge', ProductCamLiftHinge::class, $row['cam_lift_hinge'] ?? null, $product->cam_lift_hinge_id);
        self::namedRelation($product, 'productStcRating', ProductStcRating::class, $row['stc_rating'] ?? null, $product->stc_rating_id);
        self::namedRelation($product, 'productFireLabel', ProductFireLabel::class, $row['fire_label'] ?? null, $product->fire_label_id);
        self::namedRelation($product, 'productThickness', ProductThickness::class, $row['thickness'] ?? null, $product->thickness_id);
        self::namedRelation($product, 'manufacturer', Manufacturer::class, $row['manufacturer_name'] ?? null, $product->manufacturer_id);
        self::namedRelation($product, 'category', ProductCategory::class, $row['category_name'] ?? null, $product->product_category_id);
        self::subcategory($product, $row);
        self::type($product, $row);
        self::namedRelation($product, 'productModel', ProductModel::class, $row['model_name'] ?? null, $product->product_model_id);
        self::namedRelation($product, 'glassType', WindowGlassType::class, $row['glass_type']['name'] ?? null, $row['glass_type']['id'] ?? $product->window_glass_type_id);
        self::namedRelation($product, 'glazingType', WindowGlazingType::class, $row['glazing_type']['name'] ?? null, $row['glazing_type']['id'] ?? $product->window_glazing_type_id);
        self::namedRelation($product, 'seal', WindowSeal::class, $row['seal']['name'] ?? null, $row['seal']['id'] ?? $product->window_seal_id);
        self::namedRelation($product, 'creator', User::class, $row['created_by_name'] ?? null, $product->created_by);
        self::namedRelation($product, 'editor', User::class, $row['updated_by_name'] ?? null, $product->updated_by);
        self::many($product, 'configurations', DoorConfiguration::class, $row['configurations'] ?? []);
        self::many($product, 'frames', DoorFrame::class, $row['frames'] ?? []);
        self::many($product, 'panels', DoorPanel::class, $row['panels'] ?? []);
        self::many($product, 'finishes', DoorFinish::class, $row['finishes'] ?? []);
        self::many($product, 'hinges', DoorHinge::class, $row['hinges'] ?? []);
        self::many($product, 'soundSeals', DoorSoundSeal::class, $row['sound_seals'] ?? []);
        self::many($product, 'visionLights', DoorVisionLight::class, $row['vision_lights'] ?? []);
        self::many($product, 'thresholds', DoorThreshold::class, $row['thresholds'] ?? []);
        self::many($product, 'handings', DoorHanding::class, $row['handings'] ?? []);
        self::many($product, 'constructions', DoorConstruction::class, $row['constructions'] ?? []);
        self::linked($product, 'parts', $row['parts'] ?? []);
        self::linked($product, 'doors', $row['doors'] ?? []);
        self::assignStatePrices($product, $row['state_prices'] ?? []);
        self::assignOperations($product, $row['operations'] ?? []);
    }

    /**
     * @return array{id: int, name: string}|null
     */
    private static function namedPair(mixed $id, mixed $name): ?array
    {
        if ($id === null || $id === '' || $name === null || $name === '') {
            return null;
        }

        return [
            'id' => (int) $id,
            'name' => (string) $name,
        ];
    }

    /**
     * @param  class-string<Model>  $class
     */
    private static function namedRelation(Product $product, string $relation, string $class, mixed $name, mixed $id): void
    {
        if (($id === null || $id === '') && ($name === null || $name === '')) {
            $product->setRelation($relation, null);

            return;
        }

        $model = new $class;
        $model->forceFill([
            'id' => $id === null || $id === '' ? null : (int) $id,
            'name' => $name === null ? null : (string) $name,
        ]);
        $model->exists = $id !== null && $id !== '';
        $product->setRelation($relation, $model);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private static function subcategory(Product $product, array $row): void
    {
        if (! $product->product_subcategory_id && empty($row['subcategory_name'])) {
            $product->setRelation('subcategory', null);

            return;
        }

        $model = new ProductSubcategory;
        $model->forceFill([
            'id' => $product->product_subcategory_id ? (int) $product->product_subcategory_id : null,
            'name' => $row['subcategory_name'] ?? null,
            'kind' => $row['subcategory_kind'] ?? null,
            'product_category_id' => $product->product_category_id,
        ]);
        $model->exists = (bool) $product->product_subcategory_id;
        $product->setRelation('subcategory', $model);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private static function type(Product $product, array $row): void
    {
        $name = $row['type_name'] ?? null;

        if (! $product->product_type_id && ($name === null || $name === '')) {
            $product->setRelation('productType', null);

            return;
        }

        $model = new ProductType;
        $model->forceFill([
            'id' => $product->product_type_id ? (int) $product->product_type_id : null,
            'name' => $name,
            'allows_parts' => is_string($name) && $name !== ''
                ? ProductType::allowsPartsFromName($name)
                : false,
        ]);
        $model->exists = (bool) $product->product_type_id;
        $product->setRelation('productType', $model);
    }

    /**
     * @param  class-string<Model>  $class
     * @param  list<array<string, mixed>>  $items
     */
    private static function many(Product $product, string $relation, string $class, array $items): void
    {
        $models = [];

        foreach ($items as $item) {
            if (! isset($item['id'])) {
                continue;
            }

            $model = new $class;
            $model->forceFill([
                'id' => (int) $item['id'],
                'name' => (string) ($item['name'] ?? ''),
            ]);
            $model->exists = true;
            $models[] = $model;
        }

        $product->setRelation($relation, new EloquentCollection($models));
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private static function linked(Product $product, string $relation, array $items): void
    {
        $models = [];

        foreach ($items as $item) {
            if (! isset($item['id'])) {
                continue;
            }

            $model = new Product;
            $model->forceFill([
                'id' => (int) $item['id'],
                'name' => (string) ($item['name'] ?? ''),
                'abbreviation' => $item['abbreviation'] ?? null,
                'description' => $item['description'] ?? null,
            ]);
            $model->exists = true;
            $models[] = $model;
        }

        $product->setRelation($relation, new EloquentCollection($models));
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private static function assignStatePrices(Product $product, array $items): void
    {
        $models = [];

        foreach ($items as $item) {
            $price = new ProductStatePrice;
            $price->forceFill([
                'id' => $item['id'] ?? null,
                'product_id' => $product->id,
                'tax_state_id' => $item['tax_state_id'] ?? null,
                'tax_rate' => $item['tax_rate'] ?? null,
                'price' => $item['price'] ?? null,
                'markup_percent' => $item['markup_percent'] ?? null,
                'min_markup_percent' => $item['min_markup_percent'] ?? null,
            ]);
            $price->exists = isset($item['id']);
            $taxState = is_array($item['tax_state'] ?? null) ? $item['tax_state'] : null;

            if ($taxState) {
                $state = new TaxState;
                $state->forceFill([
                    'id' => $taxState['id'] ?? null,
                    'name' => $taxState['name'] ?? null,
                    'rate' => $taxState['rate'] ?? null,
                ]);
                $state->exists = isset($taxState['id']);
                $price->setRelation('taxState', $state);
            } else {
                $price->setRelation('taxState', null);
            }

            $models[] = $price;
        }

        $product->setRelation('statePrices', new EloquentCollection($models));
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private static function assignOperations(Product $product, array $items): void
    {
        $models = [];

        foreach ($items as $item) {
            $operation = new ProductOperation;
            $operation->forceFill([
                'id' => $item['id'] ?? null,
                'product_id' => $product->id,
                'operation' => $item['operation'] ?? null,
                'user_id' => $item['user_id'] ?? null,
            ]);
            $operation->exists = isset($item['id']);
            $user = null;

            if (! empty($item['user_id']) || ! empty($item['user_name'])) {
                $user = new User;
                $user->forceFill([
                    'id' => $item['user_id'] ?? null,
                    'name' => $item['user_name'] ?? null,
                ]);
                $user->exists = ! empty($item['user_id']);
            }

            $operation->setRelation('user', $user);
            $models[] = $operation;
        }

        $product->setRelation('operations', new EloquentCollection($models));
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private static function names(mixed $value): array
    {
        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : [];
        }

        if (! is_array($value)) {
            return [];
        }

        $names = [];

        foreach ($value as $item) {
            if (! is_array($item) || ! isset($item['id'])) {
                continue;
            }

            $names[] = [
                'id' => (int) $item['id'],
                'name' => (string) ($item['name'] ?? ''),
            ];
        }

        return $names;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function parts(mixed $value): array
    {
        $rows = [];

        foreach (self::items($value) as $item) {
            $rows[] = [
                'id' => (int) $item['id'],
                'name' => (string) ($item['name'] ?? ''),
                'abbreviation' => $item['abbreviation'] ?? null,
                'description' => $item['description'] ?? null,
            ];
        }

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function statePrices(mixed $value): array
    {
        $rows = [];

        foreach (self::items($value) as $item) {
            $taxState = is_array($item['tax_state'] ?? null) ? $item['tax_state'] : null;
            $rows[] = [
                'id' => isset($item['id']) ? (int) $item['id'] : null,
                'tax_state_id' => isset($item['tax_state_id']) ? (int) $item['tax_state_id'] : null,
                'tax_state' => $taxState ? [
                    'id' => (int) ($taxState['id'] ?? 0),
                    'name' => (string) ($taxState['name'] ?? ''),
                    'abbreviation' => TaxState::abbreviationFor((string) ($taxState['name'] ?? '')),
                    'rate' => isset($taxState['rate']) ? (float) $taxState['rate'] : null,
                ] : null,
                'tax_rate' => isset($item['tax_rate']) ? (float) $item['tax_rate'] : null,
                'price' => $item['price'] ?? null,
                'markup_percent' => $item['markup_percent'] ?? null,
                'min_markup_percent' => $item['min_markup_percent'] ?? null,
            ];
        }

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function operations(mixed $value): array
    {
        $rows = [];

        foreach (self::items($value) as $item) {
            $rows[] = [
                'id' => (int) ($item['id'] ?? 0),
                'operation' => (string) ($item['operation'] ?? ''),
                'user_id' => isset($item['user_id']) ? (int) $item['user_id'] : null,
                'user_name' => $item['user_name'] ?? null,
                'happened_on' => $item['happened_on'] ?? null,
            ];
        }

        usort($rows, fn (array $left, array $right): int => $left['id'] <=> $right['id']);

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function items(mixed $value): array
    {
        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : [];
        }

        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter($value, fn (mixed $item): bool => is_array($item) && isset($item['id'])));
    }
}
