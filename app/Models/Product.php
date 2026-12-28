<?php

namespace App\Models;

use App\Models\Concerns\HasUuidRouteKey;
use App\Support\ProductSecureStore;
use App\Support\ProductSpec;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Product extends Model
{
    use HasUuidRouteKey;

    public const KIND_DOOR = 'door';

    public const KIND_WINDOW = 'window';

    public const KIND_PART = 'part';

    public const KINDS = [
        self::KIND_DOOR,
        self::KIND_WINDOW,
        self::KIND_PART,
    ];

    protected $fillable = [
        'uuid',
        'manufacturer_id',
        'product_type_id',
        'product_category_id',
        'product_subcategory_id',
        'product_model_id',
        'name',
        'abbreviation',
        'sku',
        'kind',
        'kind_id',
        'description',
        'notes',
        'rf_shielding',
        'sci_standard',
        'sci_standard_id',
        'cam_lift_hinge',
        'cam_lift_hinge_id',
        'stc_rating',
        'stc_rating_id',
        'ada',
        'fire_label',
        'fire_label_id',
        'thickness',
        'thickness_id',
        'area_tested',
        'weight',
        'window_glass_type_id',
        'window_glazing_type_id',
        'window_seal_id',
        'created_by',
        'updated_by',
    ];

    protected $appends = [
        'kind',
        'sci_standard',
        'cam_lift_hinge',
        'stc_rating',
        'fire_label',
        'thickness',
    ];

    protected function casts(): array
    {
        return [
            'weight' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Product $product): void {
            $product->uuid ??= (string) Str::uuid();
            $product->syncKindAndType();
            $product->syncProductModel();
        });

        static::updating(function (Product $product): void {
            $product->syncKindAndType();
            $product->syncProductModel();
        });

        static::saved(function (Product $product): void {
            $productId = $product->id;

            DB::afterCommit(function () use ($productId): void {
                $saved = Product::query()->find($productId);

                if ($saved) {
                    ProductSecureStore::save($saved);
                }
            });
        });

        static::deleting(function (Product $product): void {
            ProductSecureStore::delete((int) $product->id);
        });
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function operations(): HasMany
    {
        return $this->hasMany(ProductOperation::class)->orderBy('id');
    }

    public function manufacturer(): BelongsTo
    {
        return $this->belongsTo(Manufacturer::class);
    }

    public function productType(): BelongsTo
    {
        return $this->belongsTo(ProductType::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'product_category_id');
    }

    public function subcategory(): BelongsTo
    {
        return $this->belongsTo(ProductSubcategory::class, 'product_subcategory_id');
    }

    public function productModel(): BelongsTo
    {
        return $this->belongsTo(ProductModel::class);
    }

    public function productKind(): BelongsTo
    {
        return $this->belongsTo(ProductKind::class, 'kind_id');
    }

    public function productSciStandard(): BelongsTo
    {
        return $this->belongsTo(ProductSciStandard::class, 'sci_standard_id');
    }

    public function productCamLiftHinge(): BelongsTo
    {
        return $this->belongsTo(ProductCamLiftHinge::class, 'cam_lift_hinge_id');
    }

    public function productStcRating(): BelongsTo
    {
        return $this->belongsTo(ProductStcRating::class, 'stc_rating_id');
    }

    public function productFireLabel(): BelongsTo
    {
        return $this->belongsTo(ProductFireLabel::class, 'fire_label_id');
    }

    public function productThickness(): BelongsTo
    {
        return $this->belongsTo(ProductThickness::class, 'thickness_id');
    }

    public function windowStcRatings(): BelongsToMany
    {
        return $this->belongsToMany(ProductStcRating::class, 'product_window_stc')
            ->orderBy('name');
    }

    public function windowThicknesses(): BelongsToMany
    {
        return $this->belongsToMany(ProductThickness::class, 'product_window_thickness')
            ->orderBy('name');
    }

    public function windowWeights(): BelongsToMany
    {
        return $this->belongsToMany(ProductWeight::class, 'product_window_weight')
            ->orderBy('name');
    }

    public function windowClassTypes(): BelongsToMany
    {
        return $this->belongsToMany(ProductClassType::class, 'product_window_class_type')
            ->orderBy('name');
    }

    public function windowGlasses(): BelongsToMany
    {
        return $this->belongsToMany(WindowGlassType::class, 'product_window_glass')
            ->orderBy('name');
    }

    public function parts(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'product_part', 'product_id', 'part_id')
            ->withTimestamps()
            ->orderBy('name');
    }

    public function doors(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'product_part', 'part_id', 'product_id')
            ->withTimestamps()
            ->orderBy('name');
    }

    public function configurations(): BelongsToMany
    {
        return $this->belongsToMany(DoorConfiguration::class, 'product_door_configuration')
            ->withTimestamps()
            ->orderBy('name');
    }

    public function frames(): BelongsToMany
    {
        return $this->belongsToMany(DoorFrame::class, 'product_door_frame')
            ->withTimestamps()
            ->orderBy('name');
    }

    public function panels(): BelongsToMany
    {
        return $this->belongsToMany(DoorPanel::class, 'product_door_panel')
            ->withTimestamps()
            ->orderBy('name');
    }

    public function finishes(): BelongsToMany
    {
        return $this->belongsToMany(DoorFinish::class, 'product_door_finish')
            ->withTimestamps()
            ->orderBy('name');
    }

    public function hinges(): BelongsToMany
    {
        return $this->belongsToMany(DoorHinge::class, 'product_door_hinge')
            ->withTimestamps()
            ->orderBy('name');
    }

    public function soundSeals(): BelongsToMany
    {
        return $this->belongsToMany(DoorSoundSeal::class, 'product_door_sound_seal')
            ->withTimestamps()
            ->orderBy('name');
    }

    public function visionLights(): BelongsToMany
    {
        return $this->belongsToMany(DoorVisionLight::class, 'product_door_vision_light')
            ->withTimestamps()
            ->orderBy('name');
    }

    public function thresholds(): BelongsToMany
    {
        return $this->belongsToMany(DoorThreshold::class, 'product_door_threshold')
            ->withTimestamps()
            ->orderBy('name');
    }

    public function handings(): BelongsToMany
    {
        return $this->belongsToMany(DoorHanding::class, 'product_door_handing')
            ->withTimestamps()
            ->orderBy('name');
    }

    public function statePrices(): HasMany
    {
        return $this->hasMany(ProductStatePrice::class)
            ->orderBy('id');
    }

    public function constructions(): BelongsToMany
    {
        return $this->belongsToMany(DoorConstruction::class, 'product_door_construction')
            ->withTimestamps()
            ->orderBy('name');
    }

    public function glassType(): BelongsTo
    {
        return $this->belongsTo(WindowGlassType::class, 'window_glass_type_id');
    }

    public function glazingType(): BelongsTo
    {
        return $this->belongsTo(WindowGlazingType::class, 'window_glazing_type_id');
    }

    public function seal(): BelongsTo
    {
        return $this->belongsTo(WindowSeal::class, 'window_seal_id');
    }

    public function syncProductModel(): void
    {
        if ($this->product_model_id) {
            $model = $this->relationLoaded('productModel')
                ? $this->productModel
                : ProductModel::query()->find($this->product_model_id);

            if ($model) {
                $this->name = $model->name;
            }

            return;
        }

        if (! filled($this->name)) {
            return;
        }

        $model = ProductModel::firstOrCreateByName((string) $this->name);
        $this->product_model_id = $model->id;
        $this->name = $model->name;
    }

    public function scopeWhereKind(Builder $query, string $kind): Builder
    {
        return $query->where('kind_id', ProductKind::idFor($kind));
    }

    public function scopeWhereKindIn(Builder $query, array $kinds): Builder
    {
        $ids = array_values(array_filter(array_map(
            fn (string $kind): ?int => ProductKind::idFor($kind),
            $kinds,
        )));

        return $query->whereIn('kind_id', $ids === [] ? [0] : $ids);
    }

    public function scopeOrderByKindName(Builder $query, string $direction = 'asc'): Builder
    {
        $direction = strtolower($direction) === 'desc' ? 'desc' : 'asc';

        return $query->orderBy(
            ProductKind::query()->select('name')->whereColumn('product_kinds.id', 'products.kind_id'),
            $direction,
        );
    }

    public function getKindAttribute(): ?string
    {
        return $this->lookupName('kind_id', 'productKind');
    }

    public function setKindAttribute(mixed $value): void
    {
        $this->assignLookup('kind_id', 'productKind', ProductKind::class, $value);
    }

    public function getSciStandardAttribute(): ?string
    {
        return $this->lookupName('sci_standard_id', 'productSciStandard');
    }

    public function setSciStandardAttribute(mixed $value): void
    {
        $this->assignLookup('sci_standard_id', 'productSciStandard', ProductSciStandard::class, $value);
    }

    public function getCamLiftHingeAttribute(): ?string
    {
        return $this->lookupName('cam_lift_hinge_id', 'productCamLiftHinge');
    }

    public function setCamLiftHingeAttribute(mixed $value): void
    {
        $this->assignLookup('cam_lift_hinge_id', 'productCamLiftHinge', ProductCamLiftHinge::class, $value);
    }

    public function getStcRatingAttribute(): ?string
    {
        return $this->lookupName('stc_rating_id', 'productStcRating');
    }

    public function setStcRatingAttribute(mixed $value): void
    {
        $this->assignLookup('stc_rating_id', 'productStcRating', ProductStcRating::class, ProductSpec::stc($value));
    }

    public function getFireLabelAttribute(): ?string
    {
        return $this->lookupName('fire_label_id', 'productFireLabel');
    }

    public function setFireLabelAttribute(mixed $value): void
    {
        $this->assignLookup('fire_label_id', 'productFireLabel', ProductFireLabel::class, $value);
    }

    public function getThicknessAttribute(): ?string
    {
        return $this->lookupName('thickness_id', 'productThickness');
    }

    public function setThicknessAttribute(mixed $value): void
    {
        $this->assignLookup('thickness_id', 'productThickness', ProductThickness::class, ProductSpec::thickness($value));
    }

    public function syncKindAndType(): void
    {
        if (! $this->product_type_id) {
            $this->product_type_id = ProductType::firstOrCreateForKind(
                in_array($this->kind, self::KINDS, true) ? $this->kind : self::KIND_PART,
            )->id;
        }

        $type = $this->relationLoaded('productType')
            ? $this->productType
            : ProductType::query()->find($this->product_type_id);

        if ($type) {
            $this->kind = $type->kind();
        }
    }

    public function isDoor(): bool
    {
        return $this->kind === self::KIND_DOOR;
    }

    public function isWindow(): bool
    {
        return $this->kind === self::KIND_WINDOW;
    }

    public function isAssembly(): bool
    {
        return $this->isDoor() || $this->isWindow();
    }

    public function isPart(): bool
    {
        return $this->kind === self::KIND_PART;
    }

    private function lookupName(string $foreignKey, string $relation): ?string
    {
        $id = $this->attributes[$foreignKey] ?? null;

        if ($id === null || $id === '') {
            return null;
        }

        return $this->{$relation}?->name;
    }

    private function assignLookup(string $foreignKey, string $relation, string $modelClass, mixed $value): void
    {
        $name = is_scalar($value) ? trim((string) $value) : '';
        $this->attributes[$foreignKey] = $name === '' ? null : $modelClass::idFor($name);
        $this->unsetRelation($relation);
    }

    public function sellPriceForState(?string $projectState): ?float
    {
        $this->loadMissing(['statePrices.taxState']);

        $taxState = TaxState::findForProjectState($projectState);
        $matched = $taxState
            ? $this->statePrices->firstWhere('tax_state_id', $taxState->id)
            : null;

        if ($matched?->price !== null) {
            return $this->pricedAmount($matched->price, $matched->markup_percent);
        }

        $fallback = $this->statePrices->first(
            fn (ProductStatePrice $row): bool => $row->price !== null,
        );

        if ($fallback) {
            return $this->pricedAmount($fallback->price, $fallback->markup_percent);
        }

        return null;
    }

    private function pricedAmount(mixed $base, mixed $markup): float
    {
        $amount = (float) $base;

        if ($markup === null || $markup === '') {
            return round($amount, 2);
        }

        return round($amount * (1 + ((float) $markup / 100)), 2);
    }
}
