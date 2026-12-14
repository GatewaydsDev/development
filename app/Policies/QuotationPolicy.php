<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\Quotation;
use App\Models\User;
use App\Support\ClientPortalAccess;
use App\Support\ProjectAccess;
use App\Support\QuotationAccess;

class QuotationPolicy
{
    public function view(User $user, Quotation $quotation): bool
    {
        if (! QuotationAccess::canView($user)) {
            return false;
        }

        if (! $quotation->project_id) {
            return ! ClientPortalAccess::canOpen($user);
        }

        $project = $quotation->relationLoaded('project') ? $quotation->project : Project::query()->find($quotation->project_id);

        return $project instanceof Project && ProjectAccess::canOpen($user, $project);
    }
}
