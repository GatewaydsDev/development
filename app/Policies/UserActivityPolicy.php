<?php

namespace App\Policies;

use App\Models\User;
use App\Models\UserActivity;

class UserActivityPolicy
{
    public function update(User $user, UserActivity $activity): bool
    {
        return false;
    }

    public function delete(User $user, UserActivity $activity): bool
    {
        return false;
    }
}
