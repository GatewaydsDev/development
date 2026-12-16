<?php

namespace App\Services\Database;

use PDO;
use Throwable;

class PostgresSchemaObjects
{
    public function __construct(private MysqlSqlTranslator $translator) {}

    /**
     * @param  (callable(string, string, string): void)|null  $progress
     * @return list<string>
     */
    public function sync(PDO $source, PDO $destination, ?callable $progress = null): array
    {
        $this->helpers($destination);
        $lines = [];
        $lines = [...$lines, ...$this->views($source, $destination, $progress)];
        $lines = [...$lines, ...$this->procedures($destination, $progress)];
        $this->report($progress, 'functions', 'done', 'No stored functions were saved in the current database.');
        $lines[] = 'No stored functions were saved in the current database.';
        $lines = [...$lines, ...$this->triggers($destination, $progress)];

        return $lines;
    }

    private function helpers(PDO $destination): void
    {
        $destination->exec('CREATE EXTENSION IF NOT EXISTS pgcrypto');
        $destination->exec(<<<'SQL'
CREATE OR REPLACE FUNCTION mysql_aes_decrypt(payload bytea, cipher_key text)
RETURNS text
LANGUAGE plpgsql
AS $$
DECLARE
    key16 bytea := decode(repeat('00', 16), 'hex');
    raw bytea;
    index integer;
BEGIN
    IF payload IS NULL OR cipher_key IS NULL THEN
        RETURN NULL;
    END IF;

    raw := convert_to(cipher_key, 'UTF8');

    FOR index IN 0..octet_length(raw) - 1 LOOP
        key16 := set_byte(key16, index % 16, get_byte(key16, index % 16) # get_byte(raw, index));
    END LOOP;

    RETURN convert_from(decrypt(payload, key16, 'aes-ecb/pad:pkcs'), 'UTF8');
EXCEPTION
    WHEN OTHERS THEN
        RETURN NULL;
END;
$$
SQL);
        $destination->exec(<<<'SQL'
CREATE OR REPLACE FUNCTION mysql_aes_encrypt(plain text, cipher_key text)
RETURNS bytea
LANGUAGE plpgsql
AS $$
DECLARE
    key16 bytea := decode(repeat('00', 16), 'hex');
    raw bytea;
    index integer;
BEGIN
    IF plain IS NULL OR cipher_key IS NULL THEN
        RETURN NULL;
    END IF;

    raw := convert_to(cipher_key, 'UTF8');

    FOR index IN 0..octet_length(raw) - 1 LOOP
        key16 := set_byte(key16, index % 16, get_byte(key16, index % 16) # get_byte(raw, index));
    END LOOP;

    RETURN encrypt(convert_to(plain, 'UTF8'), key16, 'aes-ecb/pad:pkcs');
END;
$$
SQL);
    }

    /**
     * @param  (callable(string, string, string): void)|null  $progress
     * @return list<string>
     */
    private function views(PDO $source, PDO $destination, ?callable $progress): array
    {
        $this->report($progress, 'views', 'running', 'Creating views');
        $names = $source->query("SELECT table_name FROM information_schema.views WHERE table_schema = DATABASE() ORDER BY table_name")->fetchAll(PDO::FETCH_COLUMN);
        $definitions = [];

        foreach ($names as $name) {
            $statement = $source->query('SHOW CREATE VIEW `'.$name.'`');
            $row = $statement->fetch(PDO::FETCH_ASSOC);
            $create = (string) ($row['Create View'] ?? $row['CREATE VIEW'] ?? '');
            $definitions[$name] = $this->translator->view($create);
        }

        $order = $this->order(array_keys($definitions), $definitions);

        foreach (array_reverse($order) as $name) {
            $destination->exec('DROP VIEW IF EXISTS "'.$name.'"');
        }

        $failures = [];

        foreach ($order as $name) {
            $this->report($progress, 'view:'.$name, 'running', 'Creating view '.$name);

            try {
                $destination->exec($definitions[$name]['sql']);
                $this->report($progress, 'view:'.$name, 'done', 'Created view '.$name);
            } catch (Throwable $exception) {
                $failures[] = $name;
                $this->report($progress, 'view:'.$name, 'error', 'Could not create view '.$name.'. '.$exception->getMessage());
            }
        }

        if ($failures !== []) {
            throw new \RuntimeException('Could not create '.count($failures).' views: '.implode(', ', $failures).'.');
        }

        $message = 'Created '.count($order).' views.';
        $this->report($progress, 'views', 'done', $message);

        return [$message];
    }

    /**
     * @param  array<string, array{name: string, sql: string}>  $definitions
     * @param  list<string>  $names
     * @return list<string>
     */
    private function order(array $names, array $definitions): array
    {
        $sorted = [];
        $visiting = [];

        $visit = function (string $name) use (&$visit, &$sorted, &$visiting, $names, $definitions): void {
            if (in_array($name, $sorted, true) || isset($visiting[$name])) {
                return;
            }

            $visiting[$name] = true;
            $sql = $definitions[$name]['sql'] ?? '';

            foreach ($names as $other) {
                if ($other !== $name && preg_match('/"'.preg_quote($other, '/').'"/', $sql) === 1) {
                    $visit($other);
                }
            }

            unset($visiting[$name]);
            $sorted[] = $name;
        };

        foreach ($names as $name) {
            $visit($name);
        }

        return $sorted;
    }

    /**
     * @param  (callable(string, string, string): void)|null  $progress
     * @return list<string>
     */
    private function procedures(PDO $destination, ?callable $progress): array
    {
        $this->report($progress, 'procedures', 'running', 'Creating stored procedures');
        $key = '(SELECT cipher_key FROM product_cipher_keys ORDER BY id LIMIT 1)';
        $destination->exec('DROP FUNCTION IF EXISTS product_save(bigint, text)');
        $destination->exec('DROP FUNCTION IF EXISTS product_update(bigint, text)');
        $destination->exec('DROP FUNCTION IF EXISTS product_delete(bigint)');
        $destination->exec(
            'CREATE FUNCTION product_save(p_product_id bigint, p_payload text) RETURNS void LANGUAGE sql AS $$ '
            .'INSERT INTO product_secure_store (product_id, payload, created_at, updated_at) '
            .'VALUES (p_product_id, mysql_aes_encrypt(p_payload, '.$key.'), CURRENT_TIMESTAMP, CURRENT_TIMESTAMP); $$'
        );
        $destination->exec(
            'CREATE FUNCTION product_update(p_product_id bigint, p_payload text) RETURNS void LANGUAGE sql AS $$ '
            .'UPDATE product_secure_store SET payload = mysql_aes_encrypt(p_payload, '.$key.'), updated_at = CURRENT_TIMESTAMP '
            .'WHERE product_id = p_product_id; $$'
        );
        $destination->exec(
            'CREATE FUNCTION product_delete(p_product_id bigint) RETURNS void LANGUAGE sql AS $$ '
            .'DELETE FROM product_secure_store WHERE product_id = p_product_id; $$'
        );
        $this->report($progress, 'procedures', 'done', 'Created 3 stored procedures.');

        return ['Created 3 stored procedures.'];
    }

    /**
     * @param  (callable(string, string, string): void)|null  $progress
     * @return list<string>
     */
    private function triggers(PDO $destination, ?callable $progress): array
    {
        $this->report($progress, 'triggers', 'running', 'Creating triggers');
        $destination->exec(<<<'SQL'
CREATE OR REPLACE FUNCTION gateway_reject_activity_change()
RETURNS trigger
LANGUAGE plpgsql
AS $$
BEGIN
    RAISE EXCEPTION 'Activity audit records cannot be changed.';
    RETURN NULL;
END;
$$
SQL);
        $destination->exec(<<<'SQL'
CREATE OR REPLACE FUNCTION gateway_reject_activity_delete()
RETURNS trigger
LANGUAGE plpgsql
AS $$
BEGIN
    IF coalesce(current_setting('gateway.activity_archive', true), '') <> '1' THEN
        RAISE EXCEPTION 'Activity audit records cannot be removed.';
    END IF;

    RETURN OLD;
END;
$$
SQL);

        foreach ([
            'user_activities_no_update' => ['user_activities', 'UPDATE', 'gateway_reject_activity_change'],
            'user_activities_no_delete' => ['user_activities', 'DELETE', 'gateway_reject_activity_delete'],
            'user_activity_archives_no_update' => ['user_activity_archives', 'UPDATE', 'gateway_reject_activity_change'],
            'user_activity_archives_no_delete' => ['user_activity_archives', 'DELETE', 'gateway_reject_activity_delete'],
        ] as $name => [$table, $event, $function]) {
            $destination->exec('DROP TRIGGER IF EXISTS "'.$name.'" ON "'.$table.'"');
            $destination->exec(
                'CREATE TRIGGER "'.$name.'" BEFORE '.$event.' ON "'.$table.'" FOR EACH ROW EXECUTE FUNCTION '.$function.'()'
            );
        }

        $this->report($progress, 'triggers', 'done', 'Created 4 triggers.');

        return ['Created 4 triggers.'];
    }

    /**
     * @param  (callable(string, string, string): void)|null  $progress
     */
    private function report(?callable $progress, string $id, string $status, string $message): void
    {
        if ($progress !== null) {
            $progress($id, $status, $message);
        }
    }
}
