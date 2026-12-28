<?php

namespace App\Models;

use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Model;

class SmsSuppression extends Model
{
    protected $fillable = [
        'phone_hash',
        'phone_mask',
        'reason',
    ];

    public static function hash(string $e164): string
    {
        return hash('sha256', $e164);
    }

    public static function blocked(string $phone): bool
    {
        $e164 = PhoneNumber::e164($phone);

        if ($e164 === null) {
            return false;
        }

        return self::query()->where('phone_hash', self::hash($e164))->exists();
    }

    public static function suppress(string $phone): void
    {
        $e164 = PhoneNumber::e164($phone);

        if ($e164 === null) {
            return;
        }

        self::query()->updateOrCreate(
            ['phone_hash' => self::hash($e164)],
            [
                'phone_mask' => PhoneNumber::mask($e164),
                'reason' => 'stop',
            ],
        );
    }

    public static function resume(string $phone): void
    {
        $e164 = PhoneNumber::e164($phone);

        if ($e164 === null) {
            return;
        }

        self::query()->where('phone_hash', self::hash($e164))->delete();
    }
}
