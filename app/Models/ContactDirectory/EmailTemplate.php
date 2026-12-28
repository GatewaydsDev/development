<?php

namespace App\Models\ContactDirectory;

use App\Models\Concerns\HasUuidRouteKey;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class EmailTemplate extends Model
{
    use HasUuidRouteKey, SoftDeletes;

    protected $table = 'contact_directory_email_templates';

    public const CATEGORIES = [];

    public const CATEGORY_LABELS = [];

    /**
     * @return list<array{id: string, name: string}>
     */
    public static function categoryOptionList(): array
    {
        return collect(self::categoryChoices())
            ->map(fn (string $category): array => [
                'id' => $category,
                'name' => self::CATEGORY_LABELS[$category] ?? $category,
            ])
            ->all();
    }

    /**
     * @return list<string>
     */
    public static function categoryChoices(): array
    {
        $saved = static::query()
            ->whereNotNull('category')
            ->where('category', '!=', '')
            ->distinct()
            ->orderBy('category')
            ->pluck('category');

        return collect(self::CATEGORIES)
            ->merge($saved)
            ->map(fn (mixed $category): string => trim((string) $category))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    public const VISIBILITIES = ['private', 'organization', 'supplier_request', 'contact_email'];

    public const VISIBILITY_LABELS = [
        'private' => 'Only me',
        'organization' => 'Everyone in the company',
        'supplier_request' => 'Supplier quotations',
        'contact_email' => 'Contact emails',
    ];

    /**
     * Fields grouped by the table they come from. The template form searches this list.
     *
     * @var array<string, array<string, string>>
     */
    public const FIELD_TABLES = [
        'Contacts' => [
            'contact_first_name' => 'First name',
            'contact_last_name' => 'Last name',
            'contact_job_title' => 'Job title',
            'contact_email' => 'Email',
            'contact_phone' => 'Phone',
        ],
        'Companies' => [
            'company_name' => 'Name',
            'company_address' => 'Address',
            'company_website' => 'Website',
            'company_phone' => 'Phone',
            'company_email' => 'Email',
        ],
        'Projects' => [
            'project_name' => 'Name',
            'project_number' => 'Number',
            'project_address' => 'Address',
        ],
        'Contracts' => [
            'contract_title' => 'Title',
            'contract_link' => 'Sign link',
            'recipient_name' => 'Recipient name',
            'job_name' => 'Job name',
            'job_code' => 'Job code',
            'job_customer' => 'Customer',
        ],
        'Leads' => [
            'lead_contact_name' => 'Contact name',
            'lead_company' => 'Company',
            'lead_job_name' => 'Job name',
            'lead_city' => 'City',
            'lead_email' => 'Email',
        ],
        'Inquiries' => [
            'inquiry_title' => 'Title',
            'price_request_title' => 'Price request title',
            'response_due_date' => 'Response due date',
            'rfq_number' => 'RFQ number',
            'due_date' => 'Due date',
        ],
        'Openings' => [
            'opening_label' => 'Opening',
            'opening_type' => 'Type',
        ],
        'Users' => [
            'current_user_name' => 'Name',
            'user_title' => 'Title',
            'user_email' => 'Email',
            'user_phone' => 'Phone',
            'user_email_signature' => 'Email signature',
        ],
    ];

    /**
     * @return array<string, string>
     */
    public static function placeholders(): array
    {
        $fields = [];

        foreach (self::FIELD_TABLES as $table) {
            foreach ($table as $key => $label) {
                $fields[$key] = $label;
            }
        }

        return $fields;
    }

    /**
     * @return list<array{table: string, fields: list<array{key: string, label: string}>}>
     */
    public static function fieldTables(): array
    {
        return collect(self::FIELD_TABLES)
            ->map(fn (array $fields, string $table): array => [
                'table' => $table,
                'fields' => collect($fields)
                    ->map(fn (string $label, string $key): array => ['key' => $key, 'label' => $label])
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * Repeatable blocks. A single field is one value; a list repeats once per item.
     * Add a future list here and it shows on the template form with its sample.
     *
     * @return list<array{key: string, label: string, detail: string, example: string}>
     */
    public static function listCatalog(): array
    {
        return [
            [
                'key' => 'opening_products',
                'label' => 'Products on openings',
                'detail' => 'One line for every product selected on an opening.',
                'example' => self::sampleLines('Product', [
                    ['D-101', 'Hollow metal door'],
                    ['D-102', 'Borrowed lite frame'],
                ]),
            ],
            [
                'key' => 'opening_services',
                'label' => 'Services on openings',
                'detail' => 'One line for every service selected on an opening.',
                'example' => self::sampleLines('Service', [
                    ['W-12', 'Installation'],
                ]),
            ],
        ];
    }

    /**
     * @param  list<array{0: string, 1: string}>  $rows
     */
    private static function sampleLines(string $kind, array $rows): string
    {
        return collect($rows)
            ->map(fn (array $row): string => '<p><strong>'.e($kind).':</strong> '.e($row[0]).': '.e($row[1]).'</p>')
            ->implode('');
    }

    protected $fillable = [
        'uuid',
        'name',
        'category',
        'subject',
        'body',
        'is_active',
        'owner_id',
        'visibility',
        'is_system',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_system' => 'boolean',
        ];
    }

    /** Active templates the user may use: shared ones plus their own private ones. */
    public function scopeAvailableTo(Builder $query, User $user): Builder
    {
        return $query->where('is_active', true)->visibleTo($user);
    }

    /** Shared templates plus the user's own private ones, active or not. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $query) use ($user): void {
            $query->where('owner_id', $user->id)
                ->orWhereIn('visibility', array_values(array_diff(self::VISIBILITIES, ['private'])));
        });
    }

    /** Templates offered while writing a supplier quotation. */
    public function scopeForSupplierQuotations(Builder $query, User $user): Builder
    {
        return $query->visibleTo($user)->where(function (Builder $query) use ($user): void {
            $query->whereIn('visibility', ['organization', 'supplier_request'])
                ->orWhere('owner_id', $user->id);
        });
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }
}
