<?php

namespace App\Support;

use App\Models\PasswordHistory as PasswordHistoryRecord;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class PasswordHistory
{
    public const KEEP = 5;

    public function reused(User $user, string $plain): bool
    {
        if (Hash::check($plain, (string) $user->password)) {
            return true;
        }

        if (! Schema::hasTable('password_histories')) {
            return false;
        }

        foreach (PasswordHistoryRecord::query()->where('user_id', $user->id)->latest('id')->limit(self::KEEP)->get() as $row) {
            if (Hash::check($plain, (string) $row->password)) {
                return true;
            }
        }

        return false;
    }

    public function remember(User $user): void
    {
        if (! Schema::hasTable('password_histories') || ! is_string($user->password) || $user->password === '') {
            return;
        }

        PasswordHistoryRecord::query()->create([
            'user_id' => $user->id,
            'password' => $user->password,
            'created_at' => now(),
        ]);

        $keepIds = PasswordHistoryRecord::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->limit(self::KEEP)
            ->pluck('id');

        PasswordHistoryRecord::query()
            ->where('user_id', $user->id)
            ->whereNotIn('id', $keepIds)
            ->delete();
    }
}
