<?php

namespace App\Models;

use App\Models\Concerns\HasUuidRouteKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Contractor extends Model
{
    use HasUuidRouteKey;

    public const ROLE_CONTRACTOR = 'contractor';

    public const ROLE_SUBCONTRACTOR = 'subcontractor';

    public const ROLE_OWNER = 'owner';

    public const ROLES = [
        self::ROLE_CONTRACTOR,
        self::ROLE_SUBCONTRACTOR,
        self::ROLE_OWNER,
    ];

    public const PHONE_TYPES = [
        'office',
        'mobile',
        'fax',
        'home',
        'other',
    ];

    protected $fillable = [
        'uuid',
        'name',
        'role',
        'website',
        'address_line_1',
        'address_line_2',
        'city',
        'state',
        'postal_code',
        'country',
        'notes',
    ];

    protected static function booted(): void
    {
        static::creating(function (Contractor $contractor): void {
            $contractor->uuid ??= (string) Str::uuid();
        });
    }

    public static function roleLabel(?string $role): string
    {
        return match ($role) {
            self::ROLE_OWNER => 'Owner of the project',
            self::ROLE_SUBCONTRACTOR => 'Subcontractor',
            default => 'Contractor',
        };
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(ContractorContact::class)
            ->orderByDesc('is_primary')
            ->orderBy('name');
    }

    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_contractor')
            ->withTimestamps();
    }

    public function primaryContact(): ?ContractorContact
    {
        if ($this->relationLoaded('contacts')) {
            return $this->contacts->firstWhere('is_primary', true)
                ?? $this->contacts->first();
        }

        return $this->contacts()
            ->orderByDesc('is_primary')
            ->orderBy('name')
            ->first();
    }

    public function getContactNameAttribute(): ?string
    {
        return $this->primaryContact()?->name;
    }

    public function getEmailAttribute(): ?string
    {
        return $this->primaryContact()?->email;
    }

    public function getPhoneNumberAttribute(): ?string
    {
        return $this->primaryContact()?->phone_number;
    }
}
