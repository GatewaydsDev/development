<?php

namespace App\Policies;

use App\Models\DailyOshaMeeting;
use App\Models\Project;
use App\Models\User;
use App\Support\ClientPortalAccess;
use App\Support\EmployeeAccess;
use App\Support\OshaSectionAccess;
use App\Support\ProjectAccess;

class DailyOshaMeetingPolicy
{
    public function view(User $user, DailyOshaMeeting $meeting): bool
    {
        if (! OshaSectionAccess::canView($user)) {
            return false;
        }

        $project = $meeting->relationLoaded('project') ? $meeting->project : $meeting->project()->first();

        if (ClientPortalAccess::canOpen($user)) {
            return $project instanceof Project && ClientPortalAccess::canViewProject($user, $project);
        }

        if (
            EmployeeAccess::isForeman($user)
            && ! OshaSectionAccess::canManage($user)
            && (int) $meeting->foreman_id !== (int) $user->id
        ) {
            return false;
        }

        if (! $project instanceof Project) {
            return true;
        }

        return ProjectAccess::canOpen($user, $project) || (int) $meeting->foreman_id === (int) $user->id;
    }
}
