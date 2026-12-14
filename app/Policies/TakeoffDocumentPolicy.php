<?php

namespace App\Policies;

use App\Models\TakeoffDocument;
use App\Models\User;
use App\Support\PrivateFileAccess;

class TakeoffDocumentPolicy
{
    public function view(User $user, TakeoffDocument $document): bool
    {
        $takeoff = $document->takeoff;

        return $takeoff !== null && PrivateFileAccess::takeoff($user, $takeoff, false);
    }
}
