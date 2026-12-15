<?php

namespace App\Models;

use App\Models\Concerns\HasNdaUsers;
use App\Models\Concerns\HasUuidRouteKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Company extends Model
{
    use HasNdaUsers, HasUuidRouteKey;

    protected $fillable = [
        'uuid',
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
            'nda_signed_at' => 'date',
            'nda_expires_at' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Company $company): void {
            $company->uuid ??= (string) Str::uuid();
        });
    }
}
