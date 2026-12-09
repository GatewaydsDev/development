<?php

namespace App\Models;

use App\Models\Concerns\HasUuidRouteKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OshaSection extends Model
{
    use HasUuidRouteKey, SoftDeletes;

    public const DOORS = 'Doors';

    public const HEAVY_DOORS = 'Heavy Doors';

    public const OVERHEAD_DOORS = 'Overhead Doors';

    public const INSTALLATION_TYPES = [
        self::DOORS,
        self::HEAVY_DOORS,
        self::OVERHEAD_DOORS,
    ];

    protected $fillable = [
        'title',
        'osha_code',
        'osha_category_id',
        'installation_types',
        'content',
        'key_takeaways',
        'is_active',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'installation_types' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(OshaCategory::class, 'osha_category_id');
    }

    public function presentations(): HasMany
    {
        return $this->hasMany(OshaSectionPresentation::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'osha_code' => ['nullable', 'string', 'max:50'],
            'osha_category_id' => ['nullable', 'integer', 'exists:osha_categories,id'],
            'category' => ['nullable', 'string', 'max:100'],
            'installation_types' => ['required', 'array', 'min:1'],
            'installation_types.*' => ['required', 'string', Rule::in(self::INSTALLATION_TYPES)],
            'content' => ['required', 'string', function (string $attribute, mixed $value, \Closure $fail): void {
                $text = trim(html_entity_decode(strip_tags(str_replace('&nbsp;', ' ', (string) $value))));

                if ($text === '') {
                    $fail('Enter the talking points for this safety topic.');
                }
            }],
            'key_takeaways' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function validated(Request $request, bool $creating = false): array
    {
        if ($creating && ! $request->exists('is_active')) {
            $request->merge(['is_active' => true]);
        }

        $validated = $request->validate(self::rules());

        return [
            'title' => trim($validated['title']),
            'osha_code' => self::blankToNull($validated['osha_code'] ?? null),
            'osha_category_id' => self::categoryId($validated),
            'installation_types' => array_values(array_unique($validated['installation_types'])),
            'content' => trim($validated['content']),
            'key_takeaways' => self::blankToNull($validated['key_takeaways'] ?? null),
            'is_active' => (bool) $validated['is_active'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toPayload(bool $full = false): array
    {
        $payload = [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'title' => $this->title,
            'osha_code' => $this->osha_code,
            'osha_category_id' => $this->osha_category_id,
            'category' => $this->category?->name,
            'installation_types' => array_values($this->installation_types ?? []),
            'key_takeaways' => $this->key_takeaways,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];

        if (! $full) {
            return $payload;
        }

        return $payload + [
            'content' => $this->content,
            'created_by' => $this->creator?->name,
            'updated_by' => $this->updater?->name,
            'presentations' => $this->relationLoaded('presentations')
                ? $this->presentations->map(fn (OshaSectionPresentation $presentation): array => [
                    'uuid' => $presentation->uuid,
                    'presented_on' => $presentation->presented_on?->toDateString(),
                    'presented_on_label' => $presentation->presented_on?->format('m/d/Y'),
                    'note' => $presentation->note,
                    'presented_by' => $presentation->user?->name,
                ])->values()->all()
                : [],
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private static function categoryId(array $validated): ?int
    {
        if (! empty($validated['osha_category_id'])) {
            return (int) $validated['osha_category_id'];
        }

        $name = trim((string) ($validated['category'] ?? ''));

        if ($name === '') {
            return null;
        }

        return OshaCategory::findOrCreateByName($name)->id;
    }

    private static function blankToNull(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
