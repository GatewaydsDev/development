<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\ProjectContract;
use App\Models\User;
use App\Support\ProjectAccess;

class ProjectContractPolicy
{
    public function view(User $user, ProjectContract $contract): bool
    {
        if (! $user->hasPermission('view-contracts')) {
            return false;
        }

        $project = $contract->relationLoaded('project') ? $contract->project : Project::query()->find($contract->project_id);

        return $project instanceof Project && ProjectAccess::canOpen($user, $project);
    }
}
