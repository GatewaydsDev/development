<?php

namespace App\Support;

use App\Models\Company;
use App\Models\ContactDirectory\ContactCompany;
use App\Models\Project;
use App\Models\ProjectOverview;
use App\Models\SupplierQuotation;
use App\Models\Takeoff;
use App\Models\User;
use App\Models\UserActivity;
use App\Models\UserLevel;
use App\Services\UserActivityLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NdaAccess
{
    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'is_nda' => ['sometimes', 'boolean'],
            'nda_signed_at' => ['nullable', 'date'],
            'nda_expires_at' => ['nullable', 'date'],
            'nda_notes' => ['nullable', 'string', 'max:5000'],
            'nda_user_ids' => ['sometimes', 'array'],
            'nda_user_ids.*' => ['integer', 'distinct', 'exists:users,id'],
        ];
    }

    public static function prepare(Request $request): void
    {
        $cleared = [];

        foreach (['nda_signed_at', 'nda_expires_at', 'nda_notes'] as $field) {
            if ($request->input($field) === '') {
                $cleared[$field] = null;
            }
        }

        if ($cleared !== []) {
            $request->merge($cleared);
        }
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public static function attributes(array $validated): array
    {
        $notes = trim((string) ($validated['nda_notes'] ?? ''));

        return [
            'is_nda' => (bool) ($validated['is_nda'] ?? false),
            'nda_signed_at' => $validated['nda_signed_at'] ?? null,
            'nda_expires_at' => $validated['nda_expires_at'] ?? null,
            'nda_notes' => $notes === '' ? null : $notes,
        ];
    }

    /**
     * @param  list<int|string>  $ids
     */
    public static function sync(Model $record, array $ids): void
    {
        $record->ndaUsers()->sync(
            collect($ids)
                ->map(fn (mixed $id): int => (int) $id)
                ->filter(fn (int $id): bool => $id > 0)
                ->unique()
                ->values()
                ->all(),
        );
    }

    public static function houseIsNda(): bool
    {
        return Company::query()->where('is_nda', true)->exists();
    }

    public static function covered(Model $record): bool
    {
        if ($record instanceof SupplierQuotation) {
            $takeoff = $record->relationLoaded('takeoff') ? $record->takeoff : $record->takeoff()->first();

            return $takeoff instanceof Takeoff && self::covered($takeoff);
        }

        if (array_key_exists('is_nda', $record->getAttributes()) && (bool) $record->is_nda) {
            return true;
        }

        if ($record instanceof Takeoff) {
            $project = self::freshProject($record);

            return $project instanceof Project && self::covered($project);
        }

        if ($record instanceof Project) {
            $project = self::freshProject($record);

            if (! $project instanceof Project) {
                return false;
            }

            if ((bool) $project->is_nda || self::houseIsNda()) {
                return true;
            }

            $project->loadMissing('contactCompanies');

            return $project->contactCompanies->contains(
                fn (ContactCompany $company): bool => (bool) $company->is_nda,
            );
        }

        return (bool) ($record->is_nda ?? false);
    }

    public static function allows(?User $user, Model $record): bool
    {
        if (! self::covered($record)) {
            return true;
        }

        if (! $user instanceof User) {
            return false;
        }

        if ($user->bypassesPermissionChecks()) {
            return true;
        }

        return self::whitelisted($user, $record);
    }

    /**
     * @param  Builder<Project>|Builder<ProjectOverview>  $query
     */
    public static function constrainProjects(Builder $query, ?User $user, string $projectColumn = 'projects.id'): Builder
    {
        if ($user?->bypassesPermissionChecks()) {
            return $query;
        }

        $projectType = (new Project)->getMorphClass();
        $companyType = (new ContactCompany)->getMorphClass();
        $houseType = (new Company)->getMorphClass();
        $userId = $user?->id;

        $query->where(function (Builder $query) use ($userId, $projectColumn, $projectType, $companyType, $houseType): void {
            $query->whereExists(function ($open) use ($projectColumn): void {
                $open->selectRaw('1')
                    ->from('projects as nda_projects')
                    ->whereColumn('nda_projects.id', $projectColumn)
                    ->where('nda_projects.is_nda', false)
                    ->whereNotExists(function ($house): void {
                        $house->selectRaw('1')->from('companies')->where('is_nda', true);
                    })
                    ->whereNotExists(function ($linked): void {
                        $linked->selectRaw('1')
                            ->from('project_contact_company as nda_pcc')
                            ->join('contact_companies as nda_cc', 'nda_cc.id', '=', 'nda_pcc.contact_company_id')
                            ->whereColumn('nda_pcc.project_id', 'nda_projects.id')
                            ->where('nda_cc.is_nda', true)
                            ->whereNull('nda_cc.deleted_at');
                    });
            });

            if ($userId === null) {
                return;
            }

            $query->orWhereExists(function ($listed) use ($userId, $projectColumn, $projectType): void {
                $listed->selectRaw('1')
                    ->from('nda_access_users')
                    ->where('user_id', $userId)
                    ->where('ndable_type', $projectType)
                    ->whereColumn('ndable_id', $projectColumn);
            })->orWhereExists(function ($listed) use ($userId, $projectColumn, $companyType): void {
                $listed->selectRaw('1')
                    ->from('nda_access_users')
                    ->join('project_contact_company as nda_grant_pcc', 'nda_grant_pcc.contact_company_id', '=', 'nda_access_users.ndable_id')
                    ->where('nda_access_users.user_id', $userId)
                    ->where('nda_access_users.ndable_type', $companyType)
                    ->whereColumn('nda_grant_pcc.project_id', $projectColumn);
            })->orWhereExists(function ($listed) use ($userId, $houseType): void {
                $listed->selectRaw('1')
                    ->from('nda_access_users')
                    ->join('companies as nda_house', 'nda_house.id', '=', 'nda_access_users.ndable_id')
                    ->where('nda_house.is_nda', true)
                    ->where('nda_access_users.user_id', $userId)
                    ->where('nda_access_users.ndable_type', $houseType);
            });
        });

        return $query;
    }

    /**
     * @param  Builder<Takeoff>  $query
     */
    public static function constrainTakeoffs(Builder $query, ?User $user): void
    {
        if ($user?->bypassesPermissionChecks()) {
            return;
        }

        $takeoffType = (new Takeoff)->getMorphClass();
        $projectType = (new Project)->getMorphClass();
        $companyType = (new ContactCompany)->getMorphClass();
        $houseType = (new Company)->getMorphClass();
        $userId = $user?->id;

        $query->where(function (Builder $query) use ($userId, $takeoffType, $projectType, $companyType, $houseType): void {
            $query->where(function (Builder $open): void {
                $open->where('takeoffs.is_nda', false)
                    ->where(function (Builder $open): void {
                        $open->whereNull('takeoffs.project_id')
                            ->orWhereNotExists(function ($covered): void {
                                $covered->selectRaw('1')
                                    ->from('projects as nda_projects')
                                    ->whereColumn('nda_projects.id', 'takeoffs.project_id')
                                    ->where(function ($covered): void {
                                        $covered->where('nda_projects.is_nda', true)
                                            ->orWhereExists(function ($house): void {
                                                $house->selectRaw('1')->from('companies')->where('is_nda', true);
                                            })
                                            ->orWhereExists(function ($linked): void {
                                                $linked->selectRaw('1')
                                                    ->from('project_contact_company as nda_pcc')
                                                    ->join('contact_companies as nda_cc', 'nda_cc.id', '=', 'nda_pcc.contact_company_id')
                                                    ->whereColumn('nda_pcc.project_id', 'nda_projects.id')
                                                    ->where('nda_cc.is_nda', true)
                                                    ->whereNull('nda_cc.deleted_at');
                                            });
                                    });
                            });
                    });
            });

            if ($userId === null) {
                return;
            }

            $query->orWhereExists(function ($listed) use ($userId, $takeoffType): void {
                $listed->selectRaw('1')
                    ->from('nda_access_users')
                    ->where('user_id', $userId)
                    ->where('ndable_type', $takeoffType)
                    ->whereColumn('ndable_id', 'takeoffs.id');
            })->orWhereExists(function ($listed) use ($userId, $projectType): void {
                $listed->selectRaw('1')
                    ->from('nda_access_users')
                    ->where('user_id', $userId)
                    ->where('ndable_type', $projectType)
                    ->whereColumn('ndable_id', 'takeoffs.project_id');
            })->orWhereExists(function ($listed) use ($userId, $companyType): void {
                $listed->selectRaw('1')
                    ->from('nda_access_users')
                    ->join('project_contact_company as nda_grant_pcc', 'nda_grant_pcc.contact_company_id', '=', 'nda_access_users.ndable_id')
                    ->where('nda_access_users.user_id', $userId)
                    ->where('nda_access_users.ndable_type', $companyType)
                    ->whereColumn('nda_grant_pcc.project_id', 'takeoffs.project_id');
            })->orWhere(function (Builder $house) use ($userId, $houseType): void {
                $house->whereNotNull('takeoffs.project_id')
                    ->whereExists(function ($listed) use ($userId, $houseType): void {
                        $listed->selectRaw('1')
                            ->from('nda_access_users')
                            ->join('companies as nda_house', 'nda_house.id', '=', 'nda_access_users.ndable_id')
                            ->where('nda_house.is_nda', true)
                            ->where('nda_access_users.user_id', $userId)
                            ->where('nda_access_users.ndable_type', $houseType);
                    });
            });
        });
    }

    /**
     * @param  Builder<ContactCompany>  $query
     */
    public static function constrainContactCompanies(Builder $query, ?User $user): void
    {
        if ($user?->bypassesPermissionChecks()) {
            return;
        }

        $type = (new ContactCompany)->getMorphClass();
        $userId = $user?->id;

        $query->where(function (Builder $query) use ($userId, $type): void {
            $query->where('contact_companies.is_nda', false);

            if ($userId === null) {
                return;
            }

            $query->orWhereExists(function ($listed) use ($userId, $type): void {
                $listed->selectRaw('1')
                    ->from('nda_access_users')
                    ->whereColumn('ndable_id', 'contact_companies.id')
                    ->where('ndable_type', $type)
                    ->where('user_id', $userId);
            });
        });
    }

    public static function inheritOntoProject(Project $project): void
    {
        if ($project->is_nda) {
            return;
        }

        $project->load('contactCompanies');
        $inherited = self::houseIsNda() || $project->contactCompanies->contains(
            fn (ContactCompany $company): bool => (bool) $company->is_nda,
        );

        if ($inherited) {
            $project->forceFill(['is_nda' => true])->save();
        }
    }

    public static function logView(?User $user, Request $request, Model $record): void
    {
        if (! $user instanceof User || ! self::covered($record)) {
            return;
        }

        app(UserActivityLogger::class)->log(
            $user,
            UserActivity::TYPE_PAGE_VIEW,
            'viewed nda record',
            'Opened a confidential NDA record.',
            $request,
            $record,
            [
                'nda' => true,
                'record' => class_basename($record),
            ],
        );
    }

    /**
     * @return array<string, bool>
     */
    public static function fileMetadata(Model $record): array
    {
        if (! self::covered($record)) {
            return [];
        }

        return ['nda' => true];
    }

    /**
     * @param  list<int>  $ids
     * @return list<int>
     */
    public static function flaggedProjectIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

        if ($ids === []) {
            return [];
        }

        if (self::houseIsNda()) {
            return $ids;
        }

        $own = Project::query()->whereIn('id', $ids)->where('is_nda', true)->pluck('id');
        $via = DB::table('project_contact_company as pcc')
            ->join('contact_companies as cc', 'cc.id', '=', 'pcc.contact_company_id')
            ->whereIn('pcc.project_id', $ids)
            ->where('cc.is_nda', true)
            ->whereNull('cc.deleted_at')
            ->pluck('pcc.project_id');

        return $own->merge($via)->unique()->map(fn (mixed $id): int => (int) $id)->values()->all();
    }

    /**
     * @param  list<int>  $ids
     * @return list<int>
     */
    public static function flaggedTakeoffIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

        if ($ids === []) {
            return [];
        }

        $own = Takeoff::query()->whereIn('id', $ids)->where('is_nda', true)->pluck('id');
        $projects = Takeoff::query()->whereIn('id', $ids)->whereNotNull('project_id')->pluck('project_id', 'id');
        $flaggedProjects = array_flip(self::flaggedProjectIds($projects->unique()->map(fn (mixed $id): int => (int) $id)->all()));
        $via = $projects->filter(fn (mixed $projectId): bool => isset($flaggedProjects[(int) $projectId]))->keys();

        return $own->merge($via)->unique()->map(fn (mixed $id): int => (int) $id)->values()->all();
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public static function markRows(array $rows, string $kind): array
    {
        $ids = [];

        foreach ($rows as $row) {
            if (isset($row['id'])) {
                $ids[] = (int) $row['id'];
            }
        }

        $flagged = array_flip($kind === 'takeoff' ? self::flaggedTakeoffIds($ids) : self::flaggedProjectIds($ids));

        return array_map(function (array $row) use ($flagged): array {
            $row['nda'] = isset($flagged[(int) ($row['id'] ?? 0)]);

            return $row;
        }, $rows);
    }

    /**
     * @param  Builder<Project>|Builder<ProjectOverview>  $query
     */
    public static function orProjectGrant(Builder $query, User $user, string $projectColumn = 'projects.id'): void
    {
        $projectType = (new Project)->getMorphClass();
        $companyType = (new ContactCompany)->getMorphClass();
        $houseType = (new Company)->getMorphClass();

        $query->orWhereExists(function ($listed) use ($user, $projectColumn, $projectType): void {
            $listed->selectRaw('1')
                ->from('nda_access_users')
                ->where('user_id', $user->id)
                ->where('ndable_type', $projectType)
                ->whereColumn('ndable_id', $projectColumn);
        })->orWhereExists(function ($listed) use ($user, $projectColumn, $companyType): void {
            $listed->selectRaw('1')
                ->from('nda_access_users')
                ->join('project_contact_company as nda_grant_pcc', 'nda_grant_pcc.contact_company_id', '=', 'nda_access_users.ndable_id')
                ->where('nda_access_users.user_id', $user->id)
                ->where('nda_access_users.ndable_type', $companyType)
                ->whereColumn('nda_grant_pcc.project_id', $projectColumn);
        })->orWhereExists(function ($listed) use ($user, $houseType): void {
            $listed->selectRaw('1')
                ->from('nda_access_users')
                ->join('companies as nda_house', 'nda_house.id', '=', 'nda_access_users.ndable_id')
                ->where('nda_house.is_nda', true)
                ->where('nda_access_users.user_id', $user->id)
                ->where('nda_access_users.ndable_type', $houseType);
        });
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public static function staff(): array
    {
        return User::query()
            ->whereDoesntHave('level', function (Builder $query): void {
                $query->whereIn('name', UserLevel::clientNames());
            })
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
            ])
            ->all();
    }

    private static function freshProject(Model $record): ?Project
    {
        if ($record instanceof Project) {
            if (! array_key_exists('is_nda', $record->getAttributes()) && $record->getKey()) {
                return Project::query()->find($record->getKey());
            }

            return $record;
        }

        if ($record instanceof Takeoff && $record->project_id) {
            $project = $record->relationLoaded('project') ? $record->project : null;

            if (! $project instanceof Project || ! array_key_exists('is_nda', $project->getAttributes())) {
                return Project::query()->find($record->project_id);
            }

            return $project;
        }

        return null;
    }

    private static function whitelisted(User $user, Model $record): bool
    {
        if (self::listed($user, $record)) {
            return true;
        }

        if ($record instanceof Takeoff) {
            $project = self::freshProject($record);

            return $project instanceof Project && self::whitelisted($user, $project);
        }

        if ($record instanceof SupplierQuotation) {
            $takeoff = $record->relationLoaded('takeoff') ? $record->takeoff : $record->takeoff()->first();

            return $takeoff instanceof Takeoff && self::whitelisted($user, $takeoff);
        }

        if ($record instanceof Project) {
            $project = self::freshProject($record) ?? $record;
            $project->loadMissing('contactCompanies');

            foreach ($project->contactCompanies as $company) {
                if (self::listed($user, $company)) {
                    return true;
                }
            }

            if (self::houseIsNda()) {
                $house = Company::query()->where('is_nda', true)->orderBy('id')->first();

                return $house instanceof Company && self::listed($user, $house);
            }
        }

        return false;
    }

    private static function listed(User $user, Model $record): bool
    {
        if (! $record->getKey()) {
            return false;
        }

        return DB::table('nda_access_users')
            ->where('user_id', $user->id)
            ->where('ndable_type', $record->getMorphClass())
            ->where('ndable_id', $record->getKey())
            ->exists();
    }
}
