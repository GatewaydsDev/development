<?php

namespace App\Support;

use App\Models\Project;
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
        return $user->hasUserLevel([
            UserLevel::SUPER_ADMIN,
            UserLevel::SUPER_SALES_MANAGER,
            UserLevel::ADMINISTRATOR,
            UserLevel::ADMIN,
        ]) && $user->hasPermission('create-projects');
    }

    public static function canUpdate(User $user): bool
    {
        return $user->hasUserLevel([
            UserLevel::SUPER_ADMIN,
            UserLevel::SUPER_SALES_MANAGER,
            UserLevel::ADMINISTRATOR,
            UserLevel::ADMIN,
            UserLevel::PROJECT_MANAGER,
        ]) && $user->hasPermission('update-projects');
    }

    public static function canDelete(User $user): bool
    {
        return $user->hasUserLevel([
            UserLevel::SUPER_ADMIN,
            UserLevel::SUPER_SALES_MANAGER,
            UserLevel::ADMINISTRATOR,
        ]) && $user->hasPermission('delete-projects');
    }

    public static function canViewSensitiveFields(User $user): bool
    {
        return $user->hasUserLevel([
            UserLevel::SUPER_ADMIN,
            UserLevel::SUPER_SALES_MANAGER,
            UserLevel::ADMINISTRATOR,
        ]);
    }

    /**
     * A project with no designated logins stays open to everyone who can view projects.
     * Once logins are designated, only those people and a super admin can open it.
     */
    public static function canOpen(User $user, Project $project): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        if (! $project->accessUsers()->exists()) {
            return true;
        }

        return $project->accessUsers()->whereKey($user->id)->exists();
    }

    /**
     * @param  Builder<Project>|Builder<\App\Models\ProjectOverview>  $query
     */
    public static function limitToAccessible(Builder $query, User $user, string $projectColumn = 'projects.id'): void
    {
        if ($user->isSuperAdmin()) {
            return;
        }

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
        });
    }
}

