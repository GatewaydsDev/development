<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Throwable;

class ProductSecureStore
{
    public static function save(Product $product): void
    {
        if (! self::ready()) {
            return;
        }

        $product->loadMissing([
            'manufacturer',
            'category',
            'subcategory',
            'creator',
            'editor',
            'configurations',
            'frames',
            'panels',
            'finishes',
            'hinges',
            'soundSeals',
            'visionLights',
            'thresholds',
            'handings',
            'constructions',
            'parts',
            'doors',
            'statePrices.taxState',
            'operations.user',
        ]);

        $payload = json_encode(self::document($product), JSON_UNESCAPED_UNICODE);

        if ($payload === false) {
            return;
        }

        try {
            $exists = DB::table('product_secure_store')
                ->where('product_id', $product->id)
                ->exists();

            DB::statement(
                'CALL '.($exists ? 'product_update' : 'product_save').'(?, ?)',
                [$product->id, $payload],
            );
        } catch (Throwable) {
            // The working product row is already stored. Encryption is skipped
            // when the procedures are not installed yet.
        }
    }

    public static function delete(int $productId): void
    {
        if (! self::ready()) {
            return;
        }

        try {
            DB::statement('CALL product_delete(?)', [$productId]);
        } catch (Throwable) {
            //
        }
    }

    /**
     * @return array<string, mixed>
     */
    public static function document(Product $product): array
    {
        $attributes = $product->getAttributes();
        unset($attributes['id']);

        return [
            ...$attributes,
            'kind' => $product->kind,
            'sci_standard' => $product->sci_standard,
            'cam_lift_hinge' => $product->cam_lift_hinge,
            'stc_rating' => $product->stc_rating,
            'fire_label' => $product->fire_label,
            'thickness' => $product->thickness,
            'manufacturer_name' => $product->manufacturer?->name,
            'category_name' => $product->category?->name,
            'subcategory_name' => $product->subcategory?->name,
            'created_by_name' => $product->creator?->name,
            'updated_by_name' => $product->editor?->name,
            'created_on' => $product->created_at?->format('m/d/Y'),
            'updated_on' => $product->updated_at?->format('m/d/Y'),
            'configurations' => self::named($product, 'configurations'),
            'frames' => self::named($product, 'frames'),
            'panels' => self::named($product, 'panels'),
            'finishes' => self::named($product, 'finishes'),
            'hinges' => self::named($product, 'hinges'),
            'sound_seals' => self::named($product, 'soundSeals'),
            'vision_lights' => self::named($product, 'visionLights'),
            'thresholds' => self::named($product, 'thresholds'),
            'handings' => self::named($product, 'handings'),
            'constructions' => self::named($product, 'constructions'),
            'parts' => self::linked($product, 'parts'),
            'doors' => self::linked($product, 'doors'),
            'state_prices' => $product->relationLoaded('statePrices')
                ? $product->statePrices->map(fn ($price): array => [
                    'id' => (int) $price->id,
                    'tax_state_id' => $price->tax_state_id ? (int) $price->tax_state_id : null,
                    'price' => $price->price,
                    'markup_percent' => $price->markup_percent,
                    'min_markup_percent' => $price->min_markup_percent,
                    'tax_rate' => $price->tax_rate ?? $price->taxState?->rate,
                    'tax_state' => $price->taxState ? [
                        'id' => (int) $price->taxState->id,
                        'name' => (string) $price->taxState->name,
                        'rate' => $price->taxState->rate,
                    ] : null,
                ])->values()->all()
                : [],
            'operations' => $product->relationLoaded('operations')
                ? $product->operations->map(fn ($operation): array => [
                    'id' => (int) $operation->id,
                    'operation' => (string) $operation->operation,
                    'user_id' => $operation->user_id ? (int) $operation->user_id : null,
                    'user_name' => $operation->user?->name,
                    'happened_on' => $operation->created_at?->format('m/d/Y'),
                ])->values()->all()
                : [],
        ];
    }

    public static function ready(): bool
    {
        return DB::getDriverName() === 'mysql';
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private static function named(Product $product, string $relation): array
    {
        if (! $product->relationLoaded($relation)) {
            return [];
        }

        return $product->{$relation}->map(fn ($item): array => [
            'id' => (int) $item->id,
            'name' => (string) $item->name,
        ])->values()->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function linked(Product $product, string $relation): array
    {
        if (! $product->relationLoaded($relation)) {
            return [];
        }

        return $product->{$relation}->map(fn ($item): array => [
            'id' => (int) $item->id,
            'name' => (string) $item->name,
            'abbreviation' => $item->abbreviation,
            'description' => $item->description,
        ])->values()->all();
    }
}
