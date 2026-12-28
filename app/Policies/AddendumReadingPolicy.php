<?php

namespace App\Policies;

use App\Models\AddendumReading;
use App\Models\Project;
use App\Models\User;
use App\Support\ProjectAccess;

class AddendumReadingPolicy
{
    public function view(User $user, AddendumReading $reading): bool
    {
        if (! $user->hasPermission('view-document-scanner')) {
            return false;
        }

        if (! $reading->project_id) {
            return true;
        }

        $project = $reading->relationLoaded('project') ? $reading->project : Project::query()->find($reading->project_id);

        return $project instanceof Project && ProjectAccess::canOpen($user, $project);
    }
}
