<?php

namespace App\Support;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;

class JobBidTrackerProcedure
{
    public const INSERT = 1;

    public const UPDATE = 2;

    public const DELETE = 3;

    /**
     * @return array<string, string>
     */
    public static function procedures(): array
    {
        return [
            'project_control_save' => 'project_controls',
            'job_bid_version_save' => 'job_bid_versions',
            'job_lost_bid_save' => 'job_lost_bids',
            'job_on_hold_bid_save' => 'job_on_hold_bids',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function views(): array
    {
        return [
            'v_job_bid_jobs' => <<<'SQL'
SELECT
    pc.*,
    (SELECT COUNT(*)::integer FROM job_bid_versions v WHERE v.job_code = pc.job_code) AS bid_version_count,
    (SELECT COUNT(*)::integer FROM job_lost_bids l WHERE l.job_code = pc.job_code) AS lost_bid_count,
    (SELECT COUNT(*)::integer FROM job_on_hold_bids h WHERE h.job_code = pc.job_code) AS on_hold_bid_count
FROM project_controls pc
SQL,
            'v_job_bid_versions' => <<<'SQL'
SELECT
    v.*,
    j.name AS job_name,
    j.customer_company AS job_customer_company,
    j.pipeline_status AS job_pipeline_status
FROM job_bid_versions v
LEFT JOIN project_controls j ON j.id = v.project_control_id
SQL,
            'v_job_lost_bids' => <<<'SQL'
SELECT
    l.*,
    j.name AS job_name,
    j.pipeline_status AS job_pipeline_status
FROM job_lost_bids l
LEFT JOIN project_controls j ON j.id = l.project_control_id
SQL,
            'v_job_on_hold_bids' => <<<'SQL'
SELECT
    h.*,
    j.name AS job_name,
    j.pipeline_status AS job_pipeline_status
FROM job_on_hold_bids h
LEFT JOIN project_controls j ON j.id = h.project_control_id
SQL,
        ];
    }

    public static function active(): bool
    {
        return DB::getDriverName() === 'pgsql';
    }

    public static function procedureFor(string $table): string
    {
        $procedure = array_search($table, self::procedures(), true);

        if ($procedure === false) {
            throw new RuntimeException('No job bid procedure is defined for '.$table.'.');
        }

        return $procedure;
    }

    public static function install(): void
    {
        if (! self::active()) {
            return;
        }

        DB::unprepared(self::expressionFunction());

        foreach (self::procedures() as $procedure => $table) {
            DB::unprepared('DROP PROCEDURE IF EXISTS '.$procedure.'(integer, bigint, jsonb)');
            DB::unprepared(self::procedure($procedure, $table));
            DB::unprepared("COMMENT ON PROCEDURE {$procedure}(integer, bigint, jsonb) IS 'pType 1 insert, 2 update, 3 delete.'");
        }

        foreach (self::views() as $name => $select) {
            DB::unprepared('CREATE OR REPLACE VIEW '.$name.' AS '.$select);
        }
    }

    public static function remove(): void
    {
        if (! self::active()) {
            return;
        }

        foreach (array_keys(self::views()) as $name) {
            DB::unprepared('DROP VIEW IF EXISTS '.$name);
        }

        foreach (array_keys(self::procedures()) as $procedure) {
            DB::unprepared('DROP PROCEDURE IF EXISTS '.$procedure.'(integer, bigint, jsonb)');
        }

        DB::unprepared('DROP FUNCTION IF EXISTS job_bid_payload_expression(text, text)');
        DB::unprepared('DROP PROCEDURE IF EXISTS gateway_ptype_probe(integer, bigint, jsonb)');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function call(string $procedure, int $type, ?int $id, array $payload): ?int
    {
        if (! in_array($type, [self::INSERT, self::UPDATE, self::DELETE], true)) {
            throw new RuntimeException('pType must be 1 (insert), 2 (update), or 3 (delete).');
        }

        $statement = DB::connection()->getPdo()->prepare('CALL '.$procedure.'(?, ?, ?)');
        $statement->bindValue(1, $type, PDO::PARAM_INT);
        $statement->bindValue(2, $id, $id === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $statement->bindValue(3, json_encode($payload, JSON_THROW_ON_ERROR), PDO::PARAM_STR);
        $statement->execute();
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        $statement->closeCursor();

        if (! is_array($row) || ! array_key_exists('pId', $row) || $row['pId'] === null || $row['pId'] === '') {
            return null;
        }

        return (int) $row['pId'];
    }

    /**
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    public static function read(Builder $query, string $view): Builder
    {
        if (! self::active() || ! array_key_exists($view, self::views())) {
            return $query;
        }

        return $query->from($view);
    }

    /**
     * @param  array<string, mixed>|null  $only
     * @return array<string, mixed>
     */
    public static function payload(Model $model, ?array $only = null): array
    {
        $keys = array_keys($only ?? $model->getAttributes());
        $payload = [];

        foreach ($keys as $key) {
            if ($key === $model->getKeyName()) {
                continue;
            }

            $payload[$key] = self::value($model, (string) $key);
        }

        return $payload;
    }

    public static function expressionFunction(): string
    {
        return <<<'SQL'
CREATE OR REPLACE FUNCTION job_bid_payload_expression(col text, col_type text)
RETURNS text
LANGUAGE plpgsql
IMMUTABLE
AS $$
DECLARE
    typed text;
BEGIN
    IF col_type IN ('json', 'jsonb') THEN
        RETURN format('CASE WHEN jsonb_typeof($1 -> %L) = ''null'' THEN NULL ELSE $1 -> %L END', col, col);
    END IF;

    typed := CASE
        WHEN col_type IN ('smallint', 'integer', 'bigint') THEN 'bigint'
        WHEN col_type = 'numeric' THEN 'numeric'
        WHEN col_type = 'boolean' THEN 'boolean'
        WHEN col_type = 'date' THEN 'date'
        WHEN col_type IN ('timestamp without time zone', 'timestamp with time zone') THEN 'timestamp'
        WHEN col_type = 'uuid' THEN 'uuid'
        WHEN col_type = 'double precision' THEN 'double precision'
        WHEN col_type = 'real' THEN 'real'
        ELSE 'text'
    END;

    IF typed = 'text' THEN
        RETURN format('CASE WHEN jsonb_typeof($1 -> %L) = ''null'' THEN NULL ELSE $1 ->> %L END', col, col);
    END IF;

    RETURN format(
        'CASE WHEN jsonb_typeof($1 -> %L) = ''null'' OR btrim(COALESCE($1 ->> %L, '''')) = '''' THEN NULL ELSE ($1 ->> %L)::%s END',
        col,
        col,
        col,
        typed
    );
END;
$$
SQL;
    }

    public static function procedure(string $name, string $table): string
    {
        return <<<SQL
CREATE OR REPLACE PROCEDURE {$name}(IN "pType" integer, INOUT "pId" bigint, IN "pPayload" jsonb)
LANGUAGE plpgsql
AS \$proc\$
DECLARE
    col text;
    col_type text;
    expression text;
    col_list text := '';
    val_list text := '';
    set_list text := '';
    new_id bigint;
BEGIN
    IF "pType" IS NULL OR "pType" NOT IN (1, 2, 3) THEN
        RAISE EXCEPTION 'pType must be 1 (insert), 2 (update), or 3 (delete).';
    END IF;

    IF "pType" = 3 THEN
        IF "pId" IS NULL THEN
            RAISE EXCEPTION 'pId is required when pType is 3 (delete).';
        END IF;

        EXECUTE format('DELETE FROM %I WHERE id = \$1', '{$table}') USING "pId";
        "pId" := NULL;
        RETURN;
    END IF;

    IF "pPayload" IS NULL THEN
        "pPayload" := '{}'::jsonb;
    END IF;

    FOR col, col_type IN
        SELECT c.column_name, c.data_type
        FROM information_schema.columns c
        WHERE c.table_schema = current_schema()
          AND c.table_name = '{$table}'
          AND c.column_name <> 'id'
          AND ("pPayload" ? c.column_name)
        ORDER BY c.ordinal_position
    LOOP
        expression := job_bid_payload_expression(col, col_type);

        IF "pType" = 1 THEN
            col_list := col_list || format('%I', col) || ', ';
            val_list := val_list || expression || ', ';
        ELSE
            set_list := set_list || format('%I = ', col) || expression || ', ';
        END IF;
    END LOOP;

    IF "pType" = 1 THEN
        IF col_list = '' THEN
            RAISE EXCEPTION 'pPayload has no columns to insert.';
        END IF;

        EXECUTE 'INSERT INTO {$table} (' || rtrim(col_list, ', ') || ') VALUES (' || rtrim(val_list, ', ') || ') RETURNING id'
            INTO new_id
            USING "pPayload";
        "pId" := new_id;
        RETURN;
    END IF;

    IF "pId" IS NULL THEN
        RAISE EXCEPTION 'pId is required when pType is 2 (update).';
    END IF;

    IF set_list = '' THEN
        RETURN;
    END IF;

    EXECUTE 'UPDATE {$table} SET ' || rtrim(set_list, ', ') || ' WHERE id = \$2'
        USING "pPayload", "pId";
END;
\$proc\$
SQL;
    }

    private static function value(Model $model, string $key): mixed
    {
        $value = $model->getAttribute($key);

        if ($value instanceof DateTimeInterface) {
            $cast = $model->getCasts()[$key] ?? '';

            return $cast === 'date' ? $value->format('Y-m-d') : $value->format('Y-m-d H:i:s');
        }

        return $value;
    }
}
