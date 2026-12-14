<?php

namespace App\Policies;

use App\Models\User;
use App\Models\UserActivityArchive;

class UserActivityArchivePolicy
{
    public function update(User $user, UserActivityArchive $activity): bool
    {
        return false;
    }

    public function delete(User $user, UserActivityArchive $activity): bool
    {
        return false;
    }
}
