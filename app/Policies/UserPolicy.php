<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    /**
     * Mailbox files are read from the signed-in user's own Microsoft 365 mailbox.
     */
    public function viewMailboxAttachment(User $actor, User $owner): bool
    {
        return $actor->is($owner)
            && $actor->hasPermission('view-mailbox')
            && filled($actor->microsoft_mailbox);
    }
}
