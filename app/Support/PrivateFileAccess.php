<?php

namespace App\Support;

use App\Models\Project;
use App\Models\Takeoff;
use App\Models\User;

class PrivateFileAccess
{
    public static function takeoff(User $user, Takeoff $takeoff, bool $pricing): bool
    {
        $allowed = $pricing ? TakeoffAccess::canViewPricing($user) : TakeoffAccess::canView($user);

        if (! $allowed) {
            return false;
        }

        if (! NdaAccess::allows($user, $takeoff)) {
            return false;
        }

        if (NdaAccess::covered($takeoff) && ! ClientPortalAccess::canOpen($user)) {
            return true;
        }

        if (ClientPortalAccess::canOpen($user)) {
            $project = $takeoff->relationLoaded('project') ? $takeoff->project : $takeoff->project()->first();

            return $project instanceof Project && ClientPortalAccess::canViewProject($user, $project);
        }

        if (! $takeoff->project_id) {
            return true;
        }

        $project = $takeoff->relationLoaded('project') ? $takeoff->project : $takeoff->project()->first();

        return $project instanceof Project && ProjectAccess::canOpen($user, $project);
    }
}
