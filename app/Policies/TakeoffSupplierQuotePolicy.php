<?php

namespace App\Policies;

use App\Models\TakeoffSupplierQuote;
use App\Models\User;
use App\Support\PrivateFileAccess;

class TakeoffSupplierQuotePolicy
{
    public function view(User $user, TakeoffSupplierQuote $quote): bool
    {
        $takeoff = $quote->takeoff;

        return $takeoff !== null && PrivateFileAccess::takeoff($user, $takeoff, true);
    }
}
