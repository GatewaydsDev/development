<?php

namespace App\Support;

use App\Models\ClientCompany;
use App\Models\Project;
use App\Models\User;
use App\Models\UserLevel;
use Illuminate\Database\Eloquent\Builder;

class ClientPortalAccess
{
    public static function canOpen(User $user, bool $mobile = false): bool
    {
        if (! self::allows($user, 'view-client-portal', $mobile) || $user->hasFullAccess()) {
            return false;
        }

        $company = self::company($user);

        return $company === null || $company->portalEnabled();
    }

    public static function canViewProjects(User $user, bool $mobile = false): bool
    {
        return self::canOpen($user, $mobile) && self::allows($user, 'view-assigned-projects', $mobile);
    }

    public static function canViewProgress(User $user, bool $mobile = false): bool
    {
        return self::canViewProjects($user, $mobile)
            && self::allows($user, 'view-client-job-progress', $mobile);
    }

    public static function canViewPhotos(User $user, bool $mobile = false): bool
    {
        return self::canViewProjects($user, $mobile)
            && self::allows($user, 'view-project-photos', $mobile);
    }

    public static function canViewVideos(User $user, bool $mobile = false): bool
    {
        return self::canViewProjects($user, $mobile)
            && self::allows($user, 'view-project-videos', $mobile);
    }

    public static function canUploadPhotos(User $user, bool $mobile = false): bool
    {
        return self::canViewPhotos($user, $mobile) && self::allows($user, 'upload-project-photos', $mobile);
    }

    public static function canPostInquiry(User $user, bool $mobile = false): bool
    {
        return self::canViewProjects($user, $mobile) && self::allows($user, 'post-project-inquiries', $mobile);
    }

    public static function canViewQuotations(User $user, bool $mobile = false): bool
    {
        return self::canOpen($user, $mobile) && self::allows($user, 'view-client-quotations', $mobile);
    }

    public static function canApproveQuotations(User $user, bool $mobile = false): bool
    {
        return self::canViewQuotations($user, $mobile) && self::allows($user, 'approve-client-quotations', $mobile);
    }

    public static function allows(User $user, string $permission, bool $mobile = false): bool
    {
        return $mobile ? $user->hasMobilePermission($permission) : $user->hasPermission($permission);
    }

    public static function company(User $user): ?ClientCompany
    {
        $activeId = AccessContext::stateClientCompanyId($user);

        if ($activeId) {
            $active = $user->clientCompanies()->whereKey($activeId)->first();

            if ($active) {
                return $active;
            }
        }

        return $user->clientCompanies()->first();
    }

    public static function isMaster(User $user): bool
    {
        return (bool) self::company($user)?->pivot->is_master;
    }

    /**
     * The company owner (Client Master), not an internal super administrator.
     */
    public static function companyMaster(User $user): bool
    {
        return self::canOpen($user) && self::isMaster($user);
    }

    public static function canManageTeam(User $user, bool $mobile = false): bool
    {
        return self::canOpen($user, $mobile)
            && self::allows($user, 'manage-client-team', $mobile)
            && self::company($user) !== null;
    }

    /**
     * Managers and the master see every company project; other members see the
     * whole company or only the projects delegated to them.
     *
     * @return Builder<Project>
     */
    public static function projects(User $user): Builder
    {
        $company = self::company($user);
        $granted = fn (Builder $query) => $query->whereHas(
            'clientUsers',
            fn (Builder $grants) => $grants->whereKey($user->id),
        );

        if (! $company) {
            return NdaAccess::constrainProjects(Project::query()->where($granted), $user);
        }

        $query = $company->linkedProjects();

        if ($company->pivot->is_master || $company->pivot->all_projects || $user->hasPermission('manage-client-team')) {
            return NdaAccess::constrainProjects($query, $user);
        }

        return NdaAccess::constrainProjects($query->where($granted), $user);
    }

    public static function canViewProject(User $user, Project $project): bool
    {
        return NdaAccess::allows($user, $project)
            && self::canViewProjects($user)
            && self::projects($user)->whereKey($project->id)->exists();
    }

    /**
     * Masters can manage everyone in the company, managers only viewers, and
     * nobody can edit themselves or the master through the portal.
     */
    public static function canManageMember(User $actor, ClientCompany $company, User $target): bool
    {
        if ($actor->is($target) || ! self::canManageTeam($actor)) {
            return false;
        }

        $membership = $company->users()->whereKey($target->id)->first()?->pivot;

        if (! $membership || $membership->is_master) {
            return false;
        }

        return self::isMaster($actor) || ! $target->hasPermission('manage-client-team');
    }

    public static function memberAllows(User $user, string $flag): bool
    {
        $company = self::company($user);

        if (! $company) {
            return true;
        }

        if ((bool) $company->pivot->is_master) {
            return true;
        }

        $value = $company->pivot->{$flag} ?? true;

        return (bool) $value;
    }

    public static function levelFor(bool $manager): UserLevel
    {
        $level = UserLevel::firstOrCreate(['name' => $manager ? UserLevel::CLIENT_APPROVER : UserLevel::CLIENT_VIEWER]);

        if ($level->wasRecentlyCreated) {
            $level->forceFill(['permissions' => $level->defaultPermissions()])->save();
        }

        return $level;
    }
}
