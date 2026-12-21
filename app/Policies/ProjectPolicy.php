<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;
use App\Support\ProjectAccess;

class ProjectPolicy
{
    public function before(User $user): ?bool
    {
        return $user->bypassesPermissionChecks() ? true : null;
    }

    public function open(User $user, Project $project): bool
    {
        return ProjectAccess::canOpen($user, $project);
    }

    public function view(User $user, Project $project): bool
    {
        return ProjectAccess::canView($user) && ProjectAccess::canOpen($user, $project);
    }
}
