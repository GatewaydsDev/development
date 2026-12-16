<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class ApplicationDatabase
{
    public const RECOVERY_COOKIE = 'gateway-database-recovery';

    public function missing(): bool
    {
        $request = request();

        if ($request->attributes->has('application_database_checked')) {
            return (bool) $request->attributes->get('application_database_missing');
        }

        $missing = $this->detect();
        $request->attributes->set('application_database_checked', true);
        $request->attributes->set('application_database_missing', $missing);

        return $missing;
    }

    public static function localRequest(Request $request): bool
    {
        return in_array((string) $request->server->get('REMOTE_ADDR'), ['127.0.0.1', '::1'], true);
    }

    public static function causedByMissingDatabase(Throwable $exception): bool
    {
        $current = $exception;

        while ($current instanceof Throwable) {
            if (self::isMissingMessage($current->getMessage())) {
                return true;
            }

            $current = $current->getPrevious();
        }

        return false;
    }

    public static function isMissingMessage(string $message): bool
    {
        return preg_match('/database "[^"]+" does not exist/i', $message) === 1
            || preg_match("/Unknown database '[^']+'/i", $message) === 1
            || str_contains($message, 'SQLSTATE[3D000]');
    }

    private function detect(): bool
    {
        $driver = (string) config('database.default');

        if (! in_array($driver, ['mysql', 'mariadb', 'pgsql'], true)) {
            return false;
        }

        try {
            DB::connection()->getPdo();

            return false;
        } catch (Throwable $exception) {
            if (! self::causedByMissingDatabase($exception)) {
                return false;
            }

            DB::purge($driver);

            return true;
        }
    }
}
