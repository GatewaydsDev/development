<?php

namespace App\Policies;

use App\Models\ContactDirectory\ContactCompany;
use App\Models\User;
use App\Support\NdaAccess;

class ContactCompanyPolicy
{
    public function view(User $user, ContactCompany $company): bool
    {
        return $user->hasPermission('manage-contacts-directory') && NdaAccess::allows($user, $company);
    }

    public function update(User $user, ContactCompany $company): bool
    {
        return $this->view($user, $company);
    }
}
