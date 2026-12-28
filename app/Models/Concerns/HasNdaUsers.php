<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

trait HasNdaUsers
{
    public function ndaUsers(): MorphToMany
    {
        return $this->morphToMany(User::class, 'ndable', 'nda_access_users')->withTimestamps();
    }
}
