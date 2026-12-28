<?php

namespace App\Models;

use App\Models\Concerns\HasNdaUsers;
use App\Models\Concerns\HasUuidRouteKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class Company extends Model
{
    use HasNdaUsers, HasUuidRouteKey;

    public const TYPE_PARENT = 'parent';

    public const TYPE_CONTRACTOR = 'contractor';

    public const TYPE_PARTNER = 'partner';

    public const TYPE_INTERNAL = 'internal';

    public const TYPE_CLIENT = 'client';

    /** @var list<string> */
    public const TYPES = [
        self::TYPE_PARENT,
        self::TYPE_INTERNAL,
        self::TYPE_CONTRACTOR,
        self::TYPE_PARTNER,
        self::TYPE_CLIENT,
    ];

    protected $fillable = [
        'uuid',
        'company_type',
        'is_client',
        'client_portal_enabled',
        'name',
        'speciality',
        'legal_name',
        'logo_path',
        'email',
        'phone_number',
        'contact_phone_number',
        'address_line_1',
        'address_line_2',
        'city',
        'state',
        'postal_code',
        'country',
        'website_url',
        'contact_url',
        'notes',
        'is_active',
        'is_nda',
        'nda_signed_at',
        'nda_expires_at',
        'nda_notes',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_nda' => 'boolean',
            'company_type' => 'string',
            'is_client' => 'boolean',
            'client_portal_enabled' => 'boolean',
            'nda_signed_at' => 'date',
            'nda_expires_at' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Company $company): void {
            $company->uuid ??= (string) Str::uuid();
            if (Schema::hasColumn('companies', 'company_type')) {
                $company->company_type ??= self::TYPE_PARENT;
            }

            if (Schema::hasColumn('companies', 'is_client')) {
                $company->is_client ??= false;
            }

            if (Schema::hasColumn('companies', 'client_portal_enabled')) {
                $company->client_portal_enabled ??= false;
            }
        });
    }

    public function isClient(): bool
    {
        return (bool) $this->is_client || $this->company_type === self::TYPE_CLIENT;
    }

    public function isParent(): bool
    {
        return ($this->company_type ?: self::TYPE_PARENT) === self::TYPE_PARENT;
    }
}
