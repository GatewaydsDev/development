<?php

namespace App\Policies;

use App\Models\InternalMessage;
use App\Models\InternalMessageAttachment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class InternalMessageAttachmentPolicy
{
    public function view(User $user, InternalMessageAttachment $attachment): bool
    {
        if (! $user->hasPermission('use-internal-chat')) {
            return false;
        }

        $message = $attachment->relationLoaded('message') ? $attachment->message : $attachment->message()->first();

        if (! $message instanceof InternalMessage) {
            return false;
        }

        if ((int) $message->user_id === (int) $user->id || (int) $message->recipient_id === (int) $user->id) {
            return true;
        }

        if ($message->group_id === null) {
            return false;
        }

        return DB::table('internal_chat_group_members')
            ->where('internal_chat_group_id', $message->group_id)
            ->where('user_id', $user->id)
            ->exists();
    }
}
