<?php

namespace App\Policies;

use App\Models\SecurityManual;
use App\Models\User;
use App\Support\SecurityManualAccess;

class SecurityManualPolicy
{
    public function viewAny(User $user): bool
    {
        return SecurityManualAccess::canView($user) || SecurityManualAccess::canManage($user);
    }

    public function view(User $user, SecurityManual $manual): bool
    {
        return SecurityManualAccess::canRead($user, $manual);
    }

    public function create(User $user): bool
    {
        return SecurityManualAccess::canManage($user);
    }

    public function update(User $user, SecurityManual $manual): bool
    {
        return SecurityManualAccess::canManage($user);
    }

    public function acknowledge(User $user, SecurityManual $manual): bool
    {
        return $manual->is_published && SecurityManualAccess::canRead($user, $manual);
    }
}
