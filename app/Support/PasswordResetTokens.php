<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PasswordResetTokens
{
    public const EXPIRE_MINUTES = 10;

    public function issue(User $user): string
    {
        $plain = bin2hex(random_bytes(32));
        $email = strtolower((string) $user->email);

        DB::table($this->table())->where('email', $email)->delete();
        DB::table($this->table())->where('user_id', $user->id)->delete();

        $row = [
            'email' => $email,
            'token' => $this->hash($plain),
            'created_at' => now(),
        ];

        if (Schema::hasColumn($this->table(), 'user_id')) {
            $row['user_id'] = $user->id;
        }

        DB::table($this->table())->insert($row);

        return $plain;
    }

    public function userFor(string $email, string $token): ?User
    {
        $email = strtolower(trim($email));
        $token = trim($token);

        if ($email === '' || $token === '' || ! preg_match('/^[a-f0-9]{64}$/', $token)) {
            $this->dummyCheck($token);

            return null;
        }

        $record = DB::table($this->table())->where('email', $email)->first();

        if ($record === null) {
            $this->dummyCheck($token);

            return null;
        }

        $created = $record->created_at ? Carbon::parse($record->created_at) : null;
        $expired = $created === null || $created->lte(now()->subMinutes(self::EXPIRE_MINUTES));
        $matches = hash_equals((string) $record->token, $this->hash($token));

        if ($expired || ! $matches) {
            return null;
        }

        $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();

        if (! $user instanceof User || ! app(PasswordResetGuard::class)->eligibleAccount($user)) {
            return null;
        }

        if (Schema::hasColumn($this->table(), 'user_id') && $record->user_id !== null && (int) $record->user_id !== (int) $user->id) {
            return null;
        }

        return $user;
    }

    public function consume(User $user): void
    {
        DB::table($this->table())->where('email', strtolower((string) $user->email))->delete();
        DB::table($this->table())->where('user_id', $user->id)->delete();
    }

    public function hash(string $token): string
    {
        return hash_hmac('sha256', $token, (string) config('app.key'));
    }

    private function dummyCheck(string $token): void
    {
        hash_equals($this->hash('0'), $this->hash($token === '' ? '1' : $token));
    }

    private function table(): string
    {
        return (string) config('auth.passwords.users.table', 'password_reset_tokens');
    }
}
