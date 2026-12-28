<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class PgcryptoItems
{
    public static function active(): bool
    {
        return DB::getDriverName() === 'pgsql';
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

        DB::unprepared('DROP VIEW IF EXISTS v_items_decrypted');
        DB::unprepared('DROP PROCEDURE IF EXISTS sp_manage_item(SMALLINT, JSONB, BIGINT, TEXT)');
        DB::unprepared('DROP FUNCTION IF EXISTS item_now_text()');
        DB::unprepared('DROP FUNCTION IF EXISTS item_normalize_timestamp(TEXT)');
        DB::unprepared('DROP FUNCTION IF EXISTS item_encrypt(TEXT, TEXT)');
        DB::unprepared('DROP FUNCTION IF EXISTS item_encryption_key(TEXT)');
        Schema::dropIfExists('item_notes');
        Schema::dropIfExists('items');
        Schema::dropIfExists('item_categories');
    }

    public static function sql(): string
    {
        $path = database_path('scripts/items_pgcrypto.sql');

        if (! is_file($path)) {
            throw new RuntimeException('The pgcrypto items SQL script is missing: '.$path);
        }

        $sql = trim((string) file_get_contents($path));

        if ($sql === '') {
            throw new RuntimeException('The pgcrypto items SQL script is empty: '.$path);
        }

        return $sql;
    }

    public static function assertInstalled(): void
    {
        foreach (['item_categories', 'items', 'item_notes'] as $table) {
            if (! Schema::hasTable($table)) {
                throw new RuntimeException('The pgcrypto items migration did not create table '.$table.'.');
            }
        }

        $procedure = DB::selectOne(
            "select 1 as present
             from pg_proc p
             join pg_namespace n on n.oid = p.pronamespace
             where n.nspname = current_schema()
               and p.proname = 'sp_manage_item'"
        );

        if ($procedure === null) {
            throw new RuntimeException('The pgcrypto items migration did not create procedure sp_manage_item.');
        }

        $view = DB::selectOne(
            "select 1 as present
             from information_schema.views
             where table_schema = current_schema()
               and table_name = 'v_items_decrypted'"
        );

        if ($view === null) {
            throw new RuntimeException('The pgcrypto items migration did not create view v_items_decrypted.');
        }
    }
}
