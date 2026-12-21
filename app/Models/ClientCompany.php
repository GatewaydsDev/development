<?php

namespace App\Models;

use App\Models\Concerns\HasUuidRouteKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class ClientCompany extends Model
{
    use HasUuidRouteKey;

    protected $fillable = ['name', 'contact_company_id', 'company_type', 'portal_enabled', 'is_client', 'client_portal_enabled'];

    protected function casts(): array
    {
        return [
            'portal_enabled' => 'boolean',
            'is_client' => 'boolean',
            'client_portal_enabled' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (ClientCompany $company): void {
            if (Schema::hasColumn('client_companies', 'company_type')) {
                $company->company_type ??= 'client';
            }

            if (Schema::hasColumn('client_companies', 'is_client')) {
                $company->is_client ??= true;
            }

            if (Schema::hasColumn('client_companies', 'portal_enabled')) {
                $company->portal_enabled ??= true;
            }

            if (Schema::hasColumn('client_companies', 'client_portal_enabled')) {
                $company->client_portal_enabled ??= $company->portal_enabled ?? true;
            }
        });

        static::saving(function (ClientCompany $company): void {
            if ($company->isDirty('client_portal_enabled') && ! $company->isDirty('portal_enabled')) {
                $company->portal_enabled = (bool) $company->client_portal_enabled;
            } elseif ($company->isDirty('portal_enabled')) {
                $company->client_portal_enabled = (bool) $company->portal_enabled;
            }
        });
    }

    public function isClient(): bool
    {
        return (bool) ($this->is_client ?? true) || ($this->company_type ?: 'client') === 'client';
    }

    public function portalEnabled(): bool
    {
        $enabled = $this->client_portal_enabled ?? $this->portal_enabled ?? true;

        return $this->isClient() && $enabled;
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'client_company_users')
            ->withPivot(['is_master', 'all_projects', 'invited_by', 'can_view_progress', 'can_view_photos', 'can_view_videos'])
            ->withTimestamps();
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    /**
     * Projects owned by this company, plus projects that list its directory company.
     *
     * @return Builder<Project>
     */
    public function linkedProjects(): Builder
    {
        return Project::query()->where(function (Builder $query): void {
            $query->where('client_company_id', $this->id);

            if ($this->contact_company_id) {
                $query->orWhereHas(
                    'contactCompanies',
                    fn (Builder $companies) => $companies->whereKey($this->contact_company_id),
                );
            }
        });
    }
}
