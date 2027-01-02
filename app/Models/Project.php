<?php

namespace App\Models;

use App\Models\Concerns\HasNdaUsers;
use App\Models\Concerns\HasUuidRouteKey;
use App\Models\ContactDirectory\ContactCompany;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Str;

class Project extends Model
{
    use HasNdaUsers, HasUuidRouteKey;

    public const PRIORITIES = [
        'low',
        'normal',
        'high',
        'urgent',
    ];

    public const SERVICE_TYPES = [
        'radio_frequency_doors',
        'sound_transmission',
        'bullet',
        'blast',
        'oversized_assemblies',
        'hurricane_and_tornado',
        'forced_entry_doors',
        'other',
    ];

    protected $fillable = [
        'uuid',
        'project_number',
        'name',
        'assigned_to',
        'project_manager_id',
        'created_by',
        'service_type',
        'project_status_id',
        'priority',
        'site_address_line_1',
        'site_address_line_2',
        'site_city',
        'site_state',
        'site_postal_code',
        'site_country',
        'estimated_start_date',
        'estimated_end_date',
        'completed_at',
        'budget_amount',
        'job_code',
        'award_status',
        'probability',
        'include_in_pipeline',
        'pricing_class_id',
        'assembly_count',
        'scope_summary',
        'bid_quote_date',
        'next_follow_up_date',
        'next_step',
        'bonding_required',
        'customer_deposit_pct',
        'payment_billing_plan',
        'lead_time_weeks_min',
        'lead_time_weeks_max',
        'lead_time_notes',
        'public_notes',
        'internal_notes',
        'is_nda',
        'nda_signed_at',
        'nda_expires_at',
        'nda_notes',
    ];

    protected function casts(): array
    {
        return [
            'estimated_start_date' => 'date',
            'estimated_end_date' => 'date',
            'completed_at' => 'datetime',
            'budget_amount' => 'decimal:2',
            'probability' => 'integer',
            'include_in_pipeline' => 'boolean',
            'assembly_count' => 'integer',
            'bid_quote_date' => 'date',
            'next_follow_up_date' => 'date',
            'customer_deposit_pct' => 'decimal:2',
            'lead_time_weeks_min' => 'integer',
            'lead_time_weeks_max' => 'integer',
            'is_nda' => 'boolean',
            'nda_signed_at' => 'date',
            'nda_expires_at' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Project $project): void {
            $project->uuid ??= (string) Str::uuid();
            $project->project_status_id ??= ProjectStatus::defaultId();
        });

        static::created(function (Project $project): void {
            if (filled($project->project_number)) {
                return;
            }

            $project->forceFill([
                'project_number' => static::nextNumber(),
            ])->saveQuietly();
        });

        static::deleting(function (Project $project): void {
            $project->addendums()->get()->each(function (ProjectAddendum $addendum): void {
                $addendum->deleteStoredDocument();
            });
        });
    }

    public static function numberPrefix(?int $year = null): string
    {
        return 'GDS-'.($year ?? (int) now()->year).'-';
    }

    public static function nextNumber(?int $year = null): string
    {
        $year ??= (int) now()->year;
        $prefix = static::numberPrefix($year);
        $latest = static::query()
            ->where('project_number', 'like', $prefix.'%')
            ->pluck('project_number')
            ->map(function (mixed $number) use ($prefix): int {
                $suffix = substr((string) $number, strlen($prefix));

                return ctype_digit($suffix) ? (int) $suffix : 0;
            })
            ->max();

        return $prefix.str_pad((string) (($latest ?: 0) + 1), 4, '0', STR_PAD_LEFT);
    }

    public static function serviceTypeLabel(string $type): string
    {
        $name = ProjectScopeType::query()->where('slug', $type)->value('name');

        if (filled($name)) {
            return (string) $name;
        }

        return collect(explode('_', $type))
            ->filter()
            ->map(fn (string $part): string => ucfirst($part))
            ->implode(' ');
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(ProjectStatus::class, 'project_status_id');
    }

    public function contractors(): BelongsToMany
    {
        return $this->belongsToMany(Contractor::class, 'project_contractor')
            ->withTimestamps()
            ->orderBy('name');
    }

    public function contactCompanies(): BelongsToMany
    {
        return $this->belongsToMany(ContactCompany::class, 'project_contact_company')
            ->withTimestamps()
            ->orderBy('contact_companies.name');
    }

    public function scopes(): HasMany
    {
        return $this->hasMany(ProjectScope::class)->orderBy('scope_type');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(ProjectRevision::class)
            ->orderByDesc('revision_date')
            ->orderByDesc('id');
    }

    public function bidDates(): HasMany
    {
        return $this->hasMany(ProjectBidDate::class)
            ->orderByDesc('bid_date')
            ->orderByDesc('id');
    }

    public function addendums(): HasMany
    {
        return $this->hasMany(ProjectAddendum::class)
            ->orderByRaw('case when issued_on is null then 1 else 0 end')
            ->orderBy('issued_on')
            ->orderBy('id');
    }

    public function bids(): HasMany
    {
        return $this->hasMany(Bid::class)->latest();
    }

    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class)->latest();
    }

    public function takeoffs(): HasMany
    {
        return $this->hasMany(Takeoff::class)->latest();
    }

    public function installationEstimatePackages(): HasMany
    {
        return $this->hasMany(InstallationEstimatePackage::class)->orderBy('name');
    }

    public function installationEstimateLines(): HasManyThrough
    {
        return $this->hasManyThrough(
            InstallationEstimateLine::class,
            InstallationEstimatePackage::class,
        );
    }

    public function clientCompany(): BelongsTo
    {
        return $this->belongsTo(ClientCompany::class);
    }

    public function clientUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_client_users')
            ->withPivot(['is_owner', 'invited_by'])
            ->withTimestamps();
    }

    public function accessUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_access_users')->withTimestamps();
    }

    public function workSchedules(): HasMany
    {
        return $this->hasMany(EmployeeWorkSchedule::class)->latest('id');
    }

    public function prices(): HasMany
    {
        return $this->hasMany(ProjectPrice::class)->orderBy('sort_order')->orderBy('id');
    }

    public function pricingClass(): BelongsTo
    {
        return $this->belongsTo(PricingClass::class);
    }

    public function costItems(): HasMany
    {
        return $this->hasMany(ProjectCostItem::class)->orderBy('id');
    }

    public function paymentMilestones(): HasMany
    {
        return $this->hasMany(ProjectPaymentMilestone::class)->orderBy('id');
    }

    public function statusUpdates(): HasMany
    {
        return $this->hasMany(ProjectStatusUpdate::class)->orderByDesc('recorded_at')->orderByDesc('id');
    }

    public function references(): HasMany
    {
        return $this->hasMany(ProjectReference::class)->orderBy('id');
    }

    public function activePriceAmount(): ?float
    {
        $price = $this->relationLoaded('prices')
            ? $this->prices->first()
            : $this->prices()->first();

        if ($price !== null) {
            return (float) $price->amount;
        }

        return $this->budget_amount !== null ? (float) $this->budget_amount : null;
    }

    protected function estTotalDirectCost(): Attribute
    {
        return Attribute::get(function (): string {
            $items = $this->relationLoaded('costItems') ? $this->costItems : $this->costItems()->get();

            return number_format((float) $items->where('is_active', true)->sum(fn (ProjectCostItem $item): float => (float) $item->amount), 2, '.', '');
        });
    }

    protected function estGrossProfit(): Attribute
    {
        return Attribute::get(function (): ?string {
            $price = $this->activePriceAmount();

            if ($price === null) {
                return null;
            }

            return number_format($price - (float) $this->est_total_direct_cost, 2, '.', '');
        });
    }

    protected function estGrossMarginPct(): Attribute
    {
        return Attribute::get(function (): ?string {
            $price = $this->activePriceAmount();

            if ($price === null || $price == 0.0 || $this->est_gross_profit === null) {
                return null;
            }

            return number_format(((float) $this->est_gross_profit / $price) * 100, 2, '.', '');
        });
    }

    protected function depositRequiredAmount(): Attribute
    {
        return Attribute::get(function (): ?string {
            $price = $this->activePriceAmount();

            if ($price === null || $this->customer_deposit_pct === null) {
                return null;
            }

            return number_format($price * ((float) $this->customer_deposit_pct / 100), 2, '.', '');
        });
    }

    /**
     * @return Attribute<list<string>, never>
     */
    protected function flags(): Attribute
    {
        return Attribute::get(function (): array {
            $flags = [];
            $items = $this->relationLoaded('costItems') ? $this->costItems : $this->costItems()->get();

            if (
                $this->next_follow_up_date !== null
                && $this->next_follow_up_date->lt(today())
                && $this->award_status === 'pending'
            ) {
                $flags[] = 'FOLLOW-UP OVERDUE';
            }

            if ($items->where('is_active', true)->where('cost_category', 'material')->isEmpty()) {
                $flags[] = 'DIRECT COST INCOMPLETE';
            }

            if ($this->customer_deposit_pct === null) {
                $flags[] = 'DEPOSIT TERMS NEEDED';
            }

            return $flags;
        });
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function projectManager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'project_manager_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
