<?php

namespace App\Support;

use App\Models\Lead;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;

class LeadProcedure
{
    public const INSERT = 1;

    public const UPDATE = 2;

    public const DELETE = 3;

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
               and p.proname = 'sp_manage_lead'"
        );

        return $procedure !== null;
    }

    public static function sql(): string
    {
        $path = database_path('scripts/lead_crud.sql');

        if (! is_file($path)) {
            throw new RuntimeException('The lead CRUD SQL script is missing: '.$path);
        }

        $sql = trim((string) file_get_contents($path));

        if ($sql === '') {
            throw new RuntimeException('The lead CRUD SQL script is empty: '.$path);
        }

        return $sql;
    }

    public static function install(): void
    {
        if (! self::active()) {
            return;
        }

        DB::unprepared(self::sql());
        self::assertInstalled();
    }

    public static function remove(): void
    {
        if (! self::active()) {
            return;
        }

        DB::unprepared('DROP PROCEDURE IF EXISTS sp_manage_lead(INTEGER, BIGINT, JSONB)');
        DB::unprepared('DROP FUNCTION IF EXISTS lead_payload_bigint(JSONB, TEXT)');
        DB::unprepared('DROP FUNCTION IF EXISTS lead_payload_text(JSONB, TEXT)');
        DB::unprepared('DROP VIEW IF EXISTS lead_form');
        DB::unprepared('DROP VIEW IF EXISTS lead_listing');
        DB::unprepared('DROP VIEW IF EXISTS lead_records');
        DB::unprepared('DROP VIEW IF EXISTS lead_contractor_choices');
        DB::unprepared('DROP VIEW IF EXISTS lead_project_choices');
        DB::unprepared('DROP VIEW IF EXISTS lead_sender_records');
    }

    public static function assertInstalled(): void
    {
        if (! self::available()) {
            throw new RuntimeException('The lead CRUD migration did not create procedure sp_manage_lead.');
        }

        if (! LeadViews::available()) {
            throw new RuntimeException('The lead CRUD migration did not create view lead_listing.');
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function call(int $type, ?int $id, array $payload = []): ?int
    {
        if (! in_array($type, [self::INSERT, self::UPDATE, self::DELETE], true)) {
            throw new RuntimeException('pType must be 1 (insert), 2 (update), or 3 (delete).');
        }

        $statement = DB::connection()->getPdo()->prepare('CALL sp_manage_lead(?, ?, ?)');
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
            return $type === self::DELETE ? null : $id;
        }

        return (int) $returned;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function insert(array $payload): Lead
    {
        $id = self::call(self::INSERT, null, $payload);

        if ($id === null) {
            throw new RuntimeException('The lead insert procedure did not return an id.');
        }

        return self::lead($id);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function update(Lead $lead, array $payload): Lead
    {
        self::call(self::UPDATE, (int) $lead->id, $payload);

        return self::lead((int) $lead->id);
    }

    public static function delete(Lead $lead): void
    {
        self::call(self::DELETE, (int) $lead->id);
    }

    public static function lead(int $id): Lead
    {
        $lead = Lead::query()->find($id);

        if (! $lead instanceof Lead) {
            throw new RuntimeException('Lead '.$id.' was not found after the stored procedure.');
        }

        return $lead;
    }
}
