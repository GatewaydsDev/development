<?php

namespace App\Policies;

use App\Models\Takeoff;
use App\Models\User;
use App\Support\NdaAccess;
use App\Support\TakeoffAccess;

class TakeoffPolicy
{
    public function view(User $user, Takeoff $takeoff): bool
    {
        return TakeoffAccess::canView($user) && NdaAccess::allows($user, $takeoff);
    }

    public function update(User $user, Takeoff $takeoff): bool
    {
        return TakeoffAccess::canUpdate($user) && NdaAccess::allows($user, $takeoff);
    }

    public function delete(User $user, Takeoff $takeoff): bool
    {
        return TakeoffAccess::canDelete($user) && NdaAccess::allows($user, $takeoff);
    }
}
