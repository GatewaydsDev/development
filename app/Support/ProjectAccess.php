<?php

namespace App\Support;

use App\Models\Project;
use App\Models\ProjectOverview;
use App\Models\User;
use App\Models\UserLevel;
use Illuminate\Database\Eloquent\Builder;

class ProjectAccess
{
    public static function canView(User $user): bool
    {
        return $user->hasPermission('view-projects');
    }

    public static function canCreate(User $user): bool
    {
        if ($user->bypassesPermissionChecks()) {
            return true;
        }

        return $user->permissionGranted('create-projects', $user->hasUserLevel([
            UserLevel::SUPER_ADMIN,
            UserLevel::SUPER_SALES_MANAGER,
            UserLevel::ADMINISTRATOR,
            UserLevel::ADMIN,
        ]));
    }

    public static function canUpdate(User $user): bool
    {
        if ($user->bypassesPermissionChecks()) {
            return true;
        }

        return $user->permissionGranted('update-projects', $user->hasUserLevel([
            UserLevel::SUPER_ADMIN,
            UserLevel::SUPER_SALES_MANAGER,
            UserLevel::ADMINISTRATOR,
            UserLevel::ADMIN,
            UserLevel::PROJECT_MANAGER,
        ]));
    }

    public static function canDelete(User $user): bool
    {
        if ($user->bypassesPermissionChecks()) {
            return true;
        }

        return $user->permissionGranted('delete-projects', $user->hasUserLevel([
            UserLevel::SUPER_ADMIN,
            UserLevel::SUPER_SALES_MANAGER,
            UserLevel::ADMINISTRATOR,
        ]));
    }

    public static function canViewSensitiveFields(User $user): bool
    {
        if ($user->bypassesPermissionChecks()) {
            return true;
        }

        return $user->hasUserLevel([
            UserLevel::SUPER_ADMIN,
            UserLevel::SUPER_SALES_MANAGER,
            UserLevel::ADMINISTRATOR,
        ]);
    }

    public static function canViewCompanies(User $user): bool
    {
        return $user->hasPermission('view-project-companies');
    }

    public static function canViewAddendums(User $user): bool
    {
        return $user->hasPermission('view-project-addendums');
    }

    public static function canViewPrices(User $user): bool
    {
        return $user->hasPermission('view-project-prices');
    }

    public static function canViewRevisions(User $user): bool
    {
        return $user->hasPermission('view-project-revisions');
    }

    /**
     * A client portal user only opens projects linked to their company.
     * An internal project with no designated logins stays open to anyone who can view projects.
     * Once logins are designated, only those people and a super admin can open it.
     */
    public static function canOpen(User $user, Project $project): bool
    {
        if ($user->bypassesPermissionChecks()) {
            return true;
        }

        if (NdaAccess::covered($project)) {
            if (! NdaAccess::allows($user, $project)) {
                return false;
            }

            if (ClientPortalAccess::canOpen($user)) {
                return ClientPortalAccess::canViewProject($user, $project);
            }

            return true;
        }

        if (ClientPortalAccess::canOpen($user)) {
            return ClientPortalAccess::canViewProject($user, $project);
        }

        if (! self::belongsToAssignedCompany($user, $project)) {
            return false;
        }

        if (! $project->accessUsers()->exists()) {
            return true;
        }

        return $project->accessUsers()->whereKey($user->id)->exists();
    }

    public static function belongsToAssignedCompany(User $user, Project $project): bool
    {
        $level = $user->activeLevel() ?? $user->level;

        if (! $level || $level->resolvedScope() !== UserLevel::SCOPE_INTERNAL || ! $user->contact_company_id) {
            return true;
        }

        if (! $project->contactCompanies()->exists()) {
            return true;
        }

        return $project->contactCompanies()->whereKey($user->contact_company_id)->exists();
    }

    /**
     * @param  Builder<Project>|Builder<ProjectOverview>  $query
     */
    public static function limitToAccessible(Builder $query, User $user, string $projectColumn = 'projects.id'): void
    {
        if ($user->bypassesPermissionChecks()) {
            return;
        }

        if (ClientPortalAccess::canOpen($user)) {
            $query->whereIn($projectColumn, ClientPortalAccess::projects($user)->select('projects.id'));

            return;
        }

        NdaAccess::constrainProjects($query, $user, $projectColumn);

        $query->where(function (Builder $query) use ($user, $projectColumn): void {
            $query->whereNotExists(function ($query) use ($projectColumn): void {
                $query->selectRaw('1')
                    ->from('project_access_users')
                    ->whereColumn('project_access_users.project_id', $projectColumn);
            })->orWhereExists(function ($query) use ($user, $projectColumn): void {
                $query->selectRaw('1')
                    ->from('project_access_users')
                    ->whereColumn('project_access_users.project_id', $projectColumn)
                    ->where('project_access_users.user_id', $user->id);
            });

            NdaAccess::orProjectGrant($query, $user, $projectColumn);
        });

        $level = $user->activeLevel() ?? $user->level;

        if ($level?->resolvedScope() === UserLevel::SCOPE_INTERNAL && $user->contact_company_id) {
            $query->where(function (Builder $query) use ($user, $projectColumn): void {
                $query->whereNotExists(function ($inner) use ($projectColumn): void {
                    $inner->selectRaw('1')
                        ->from('project_contact_company')
                        ->whereColumn('project_contact_company.project_id', $projectColumn);
                })->orWhereExists(function ($inner) use ($user, $projectColumn): void {
                    $inner->selectRaw('1')
                        ->from('project_contact_company')
                        ->whereColumn('project_contact_company.project_id', $projectColumn)
                        ->where('project_contact_company.contact_company_id', $user->contact_company_id);
                });
            });
        }
    }
}
