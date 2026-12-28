<?php

namespace App\Models\ContactDirectory;

use App\Models\Concerns\HasNdaUsers;
use App\Models\Concerns\HasUuidRouteKey;
use App\Models\Employee;
use App\Models\Project;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Schema;

class ContactCompany extends Model
{
    use HasNdaUsers, HasUuidRouteKey, SoftDeletes;

    protected $table = 'contact_companies';

    public const CONTACT_DIRECTORY_TABLE = 'contact_companies';

    protected $fillable = [
        'uuid',
        'name',
        'website',
        'address_line_1',
        'address_line_2',
        'city',
        'state',
        'postal_code',
        'country',
        'notes',
        'is_active',
        'company_type',
        'is_client',
        'client_portal_enabled',
        'is_nda',
        'nda_signed_at',
        'nda_expires_at',
        'nda_notes',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_client' => 'boolean',
            'client_portal_enabled' => 'boolean',
            'is_nda' => 'boolean',
            'nda_signed_at' => 'date',
            'nda_expires_at' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (ContactCompany $company): void {
            if (Schema::hasColumn('contact_companies', 'company_type')) {
                $company->company_type ??= 'internal';
            }

            if (Schema::hasColumn('contact_companies', 'is_client')) {
                $company->is_client ??= false;
            }

            if (Schema::hasColumn('contact_companies', 'client_portal_enabled')) {
                $company->client_portal_enabled ??= false;
            }
        });

        static::saving(function (ContactCompany $company): void {
            if (! Schema::hasColumn('contact_companies', 'is_client')) {
                return;
            }

            $isClient = (bool) $company->is_client || $company->company_type === 'client';
            $company->is_client = $isClient;

            if (Schema::hasColumn('contact_companies', 'company_type') && $company->company_type !== 'parent') {
                $company->company_type = $isClient ? 'client' : ($company->company_type ?: 'internal');
            }

            if (Schema::hasColumn('contact_companies', 'client_portal_enabled') && ! $isClient) {
                $company->client_portal_enabled = false;
            }
        });
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(ContactDirectoryContact::class, 'company_id');
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class, 'contact_company_id');
    }

    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_contact_company')->withTimestamps()->orderBy('projects.name');
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(CompanyAddress::class, 'company_id')->orderByDesc('is_headquarters')->orderBy('id');
    }

    public function headquarters(): HasOne
    {
        return $this->hasOne(CompanyAddress::class, 'company_id')->where('is_headquarters', true);
    }

    public function phoneNumbers(): HasMany
    {
        return $this->hasMany(CompanyPhoneNumber::class, 'company_id')->orderBy('id');
    }

    public function emailAddresses(): HasMany
    {
        return $this->hasMany(CompanyEmailAddress::class, 'company_id')->orderBy('id');
    }

    public function primaryPhone(): HasOne
    {
        return $this->hasOne(CompanyPhoneNumber::class, 'company_id')->where('is_primary', true);
    }

    public function primaryEmail(): HasOne
    {
        return $this->hasOne(CompanyEmailAddress::class, 'company_id')->where('is_primary', true);
    }
}
