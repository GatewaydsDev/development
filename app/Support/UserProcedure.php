<?php

namespace App\Support;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;

class UserProcedure
{
    public const INSERT = 1;

    public const UPDATE = 2;

    public const ARCHIVE = 3;

    public static function active(): bool
    {
        return DB::getDriverName() === 'pgsql';
    }

    public static function available(): bool
    {
        if (! self::active()) {
            return false;
        }

        $procedure = DB::selectOne(
            "select 1 as present
             from pg_proc p
             join pg_namespace n on n.oid = p.pronamespace
             where n.nspname = current_schema()
               and p.proname = 'sp_manage_user'"
        );

        return $procedure !== null;
    }

    public static function viewAvailable(): bool
    {
        if (! self::active()) {
            return false;
        }

        $view = DB::selectOne(
            "select 1 as present
             from information_schema.views
             where table_schema = current_schema()
               and table_name = 'v_user_information'"
        );

        return $view !== null;
    }

    public static function install(): void
    {
        if (! self::active()) {
            return;
        }

        DB::unprepared(self::sql());
        self::prepareKey();
        DB::selectOne('select user_secure_backfill() as stored');
        self::assertInstalled();
    }

    public static function remove(): void
    {
        if (! self::active()) {
            return;
        }

        DB::unprepared('DROP VIEW IF EXISTS v_user_information');
        DB::unprepared('DROP PROCEDURE IF EXISTS sp_manage_user(INTEGER, BIGINT, JSONB)');
        DB::unprepared('DROP FUNCTION IF EXISTS user_secure_backfill(TEXT)');
        DB::unprepared('DROP FUNCTION IF EXISTS user_secure_store(BIGINT, TEXT)');
        DB::unprepared('DROP FUNCTION IF EXISTS user_information_json(BIGINT)');
        DB::unprepared('DROP FUNCTION IF EXISTS user_decrypt(BYTEA, TEXT)');
        DB::unprepared('DROP FUNCTION IF EXISTS user_encrypt(TEXT, TEXT)');
        DB::unprepared('DROP FUNCTION IF EXISTS user_encryption_key(TEXT)');
        DB::unprepared('DROP FUNCTION IF EXISTS user_json_bool(JSONB)');
        DB::unprepared('DROP FUNCTION IF EXISTS user_format_timestamp(TIMESTAMP)');
        DB::unprepared('DROP FUNCTION IF EXISTS user_format_date(DATE)');
        DB::unprepared('DROP FUNCTION IF EXISTS user_parse_date(TEXT)');
        DB::unprepared('DROP TABLE IF EXISTS user_secure_records');
    }

    public static function prepareKey(): void
    {
        if (! self::active()) {
            return;
        }

        DB::statement("SELECT set_config('app.encryption_key', ?, false)", [self::encryptionKey()]);
    }

    public static function encryptionKey(): string
    {
        $appKey = (string) config('app.key');

        if (str_starts_with($appKey, 'base64:')) {
            $decoded = base64_decode(substr($appKey, 7), true);
            $appKey = is_string($decoded) && $decoded !== '' ? $decoded : $appKey;
        }

        if ($appKey === '') {
            throw new RuntimeException('The application key is required to encrypt user information.');
        }

        return hash_hmac('sha256', 'gateway-user-crud', $appKey);
    }

    public static function sql(): string
    {
        $path = database_path('scripts/user_crud.sql');

        if (! is_file($path)) {
            throw new RuntimeException('The user CRUD SQL script is missing: '.$path);
        }

        $sql = trim((string) file_get_contents($path));

        if ($sql === '') {
            throw new RuntimeException('The user CRUD SQL script is empty: '.$path);
        }

        return $sql;
    }

    public static function assertInstalled(): void
    {
        if (! self::available()) {
            throw new RuntimeException('The user CRUD migration did not create procedure sp_manage_user.');
        }

        if (! self::viewAvailable()) {
            throw new RuntimeException('The user CRUD migration did not create view v_user_information.');
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function call(int $type, ?int $id, array $payload = []): ?int
    {
        if (! in_array($type, [self::INSERT, self::UPDATE, self::ARCHIVE], true)) {
            throw new RuntimeException('pType must be 1 (insert), 2 (update), or 3 (delete or archive).');
        }

        self::prepareKey();

        $statement = DB::connection()->getPdo()->prepare('CALL sp_manage_user(?, ?, ?)');
        $statement->bindValue(1, $type, PDO::PARAM_INT);
        $statement->bindValue(2, $id, $id === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $statement->bindValue(3, json_encode($payload, JSON_THROW_ON_ERROR), PDO::PARAM_STR);
        $statement->execute();
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        $statement->closeCursor();

        if (! is_array($row)) {
            return $id;
        }

        $returned = $row['pId'] ?? $row['pid'] ?? $row['p_id'] ?? null;

        if ($returned === null || $returned === '') {
            return $id;
        }

        return (int) $returned;
    }

    public static function encryptSecret(?string $secret): ?string
    {
        if ($secret === null || $secret === '') {
            return $secret;
        }

        return Crypt::encryptString($secret);
    }
}
