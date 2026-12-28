<?php

namespace App\Policies;

use App\Models\SecurityIncidentReport;
use App\Models\User;
use App\Support\SecurityManualAccess;

class SecurityIncidentReportPolicy
{
    public function viewAny(User $user): bool
    {
        return SecurityManualAccess::canView($user) || SecurityManualAccess::canManage($user);
    }

    public function view(User $user, SecurityIncidentReport $report): bool
    {
        return SecurityManualAccess::canManage($user) || (int) $report->user_id === (int) $user->id;
    }

    public function create(User $user): bool
    {
        return SecurityManualAccess::canView($user) || SecurityManualAccess::canManage($user);
    }

    public function update(User $user, SecurityIncidentReport $report): bool
    {
        return SecurityManualAccess::canManage($user);
    }
}
