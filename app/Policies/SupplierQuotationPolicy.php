<?php

namespace App\Policies;

use App\Models\SupplierQuotation;
use App\Models\Takeoff;
use App\Models\User;
use App\Support\PrivateFileAccess;
use App\Support\TakeoffAccess;

class SupplierQuotationPolicy
{
    public function view(User $user, SupplierQuotation $quotation): bool
    {
        if (! TakeoffAccess::canViewPricing($user)) {
            return false;
        }

        if (! $quotation->takeoff_id) {
            return true;
        }

        $takeoff = $quotation->relationLoaded('takeoff') ? $quotation->takeoff : Takeoff::query()->find($quotation->takeoff_id);

        return $takeoff instanceof Takeoff && PrivateFileAccess::takeoff($user, $takeoff, true);
    }
}
