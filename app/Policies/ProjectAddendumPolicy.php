<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\ProjectAddendum;
use App\Models\User;
use App\Support\ProjectAccess;

class ProjectAddendumPolicy
{
    public function view(User $user, ProjectAddendum $addendum): bool
    {
        $project = $addendum->relationLoaded('project') ? $addendum->project : Project::query()->find($addendum->project_id);

        return $project instanceof Project
            && ProjectAccess::canView($user)
            && ProjectAccess::canViewAddendums($user)
            && ProjectAccess::canOpen($user, $project);
    }
}
