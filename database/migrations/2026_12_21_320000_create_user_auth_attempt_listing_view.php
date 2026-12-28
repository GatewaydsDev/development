<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Server: php artisan migrate --path=database/migrations/2026_12_21_320000_create_user_auth_attempt_listing_view.php --force
     *
     * PostgreSQL view of sign-in and password-reset activity. SQLite tests keep the Eloquent path.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        if (! Schema::hasTable('user_activities') || ! Schema::hasTable('user_activity_archives')) {
            return;
        }

        DB::statement('DROP VIEW IF EXISTS user_auth_attempt_listing');
        DB::statement(<<<'SQL'
CREATE VIEW user_auth_attempt_listing AS
SELECT
    attempts.*,
    LOWER(TRIM(COALESCE(
        NULLIF(attempts.metadata->>'identifier', ''),
        NULLIF(attempts.metadata->>'email', ''),
        attempts.user_email,
        ''
    ))) AS identifier,
    CASE
        WHEN attempts.user_id IS NOT NULL THEN attempts.user_id::text
        WHEN LOWER(TRIM(COALESCE(
            NULLIF(attempts.metadata->>'identifier', ''),
            NULLIF(attempts.metadata->>'email', ''),
            attempts.user_email,
            ''
        ))) <> '' THEN 'email:' || LOWER(TRIM(COALESCE(
            NULLIF(attempts.metadata->>'identifier', ''),
            NULLIF(attempts.metadata->>'email', ''),
            attempts.user_email,
            ''
        )))
        ELSE 'unknown'
    END AS group_key,
    (CURRENT_DATE - attempts.occurred_at::date) AS days_ago
FROM (
    SELECT
        a.id,
        'live'::text AS source,
        a.user_id,
        u.name AS user_name,
        u.email AS user_email,
        to_char(u.last_login_at, 'MM/DD/YYYY FMHH12:MI AM') AS user_last_login_on,
        a.event_type,
        a.action,
        a.page_name,
        a.description,
        a.subject_type,
        reverse(split_part(reverse(COALESCE(a.subject_type, '')), '\\', 1)) AS subject_name,
        a.subject_id,
        a.route_name,
        a.method,
        a.path,
        a.url,
        a.ip_address,
        a.user_agent,
        a.metadata,
        a.occurred_at,
        to_char(a.occurred_at, 'MM/DD/YYYY FMHH12:MI AM') AS occurred_on
    FROM user_activities a
    LEFT JOIN users u ON u.id = a.user_id
    WHERE a.event_type IN ('login', 'password_reset')
    UNION ALL
    SELECT
        ar.id,
        'archive'::text AS source,
        ar.user_id,
        u.name AS user_name,
        u.email AS user_email,
        to_char(u.last_login_at, 'MM/DD/YYYY FMHH12:MI AM') AS user_last_login_on,
        ar.event_type,
        ar.action,
        ar.page_name,
        ar.description,
        ar.subject_type,
        reverse(split_part(reverse(COALESCE(ar.subject_type, '')), '\\', 1)) AS subject_name,
        ar.subject_id,
        ar.route_name,
        ar.method,
        ar.path,
        ar.url,
        ar.ip_address,
        ar.user_agent,
        ar.metadata,
        ar.occurred_at,
        to_char(ar.occurred_at, 'MM/DD/YYYY FMHH12:MI AM') AS occurred_on
    FROM user_activity_archives ar
    LEFT JOIN users u ON u.id = ar.user_id
    WHERE ar.event_type IN ('login', 'password_reset')
) attempts
SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('DROP VIEW IF EXISTS user_auth_attempt_listing');
    }
};
