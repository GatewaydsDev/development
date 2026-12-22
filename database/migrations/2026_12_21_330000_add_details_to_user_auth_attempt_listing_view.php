<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Server: php artisan migrate --path=database/migrations/2026_12_21_330000_add_details_to_user_auth_attempt_listing_view.php --force
     *
     * Adds JSON details for each sign-in and password-reset attempt.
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
        DB::statement($this->viewSql(Schema::hasTable('user_login_logs')));
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('DROP VIEW IF EXISTS user_auth_attempt_listing');
    }

    private function viewSql(bool $withLoginLogs): string
    {
        $loginJoin = $withLoginLogs
            ? <<<'SQL'
LEFT JOIN LATERAL (
    SELECT
        l.guard,
        l.device_type,
        l.country,
        l.region,
        l.city,
        l.latitude,
        l.longitude
    FROM user_login_logs l
    WHERE l.user_id = attempts.user_id
      AND l.event = 'login'
      AND attempts.event_type = 'login'
      AND l.created_at BETWEEN attempts.occurred_at - INTERVAL '2 minutes' AND attempts.occurred_at + INTERVAL '2 minutes'
    ORDER BY ABS(EXTRACT(EPOCH FROM (l.created_at - attempts.occurred_at)))
    LIMIT 1
) login_log ON true
SQL
            : '';

        $guard = $withLoginLogs ? 'login_log.guard' : 'NULL';
        $device = $withLoginLogs ? 'login_log.device_type' : 'NULL';
        $country = $withLoginLogs ? 'login_log.country' : 'NULL';
        $region = $withLoginLogs ? 'login_log.region' : 'NULL';
        $city = $withLoginLogs ? 'login_log.city' : 'NULL';
        $latitude = $withLoginLogs ? 'login_log.latitude' : 'NULL';
        $longitude = $withLoginLogs ? 'login_log.longitude' : 'NULL';

        return <<<SQL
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
    (CURRENT_DATE - attempts.occurred_at::date) AS days_ago,
    CASE
        WHEN COALESCE(attempts.user_agent, '') ILIKE '%Windows NT 10%' THEN 'Windows 10/11'
        WHEN COALESCE(attempts.user_agent, '') ILIKE '%Windows%' THEN 'Windows'
        WHEN COALESCE(attempts.user_agent, '') ILIKE '%Mac OS X%' OR COALESCE(attempts.user_agent, '') ILIKE '%Macintosh%' THEN 'macOS'
        WHEN COALESCE(attempts.user_agent, '') ILIKE '%Android%' THEN 'Android'
        WHEN COALESCE(attempts.user_agent, '') ILIKE '%iPhone%' OR COALESCE(attempts.user_agent, '') ILIKE '%iPad%' OR COALESCE(attempts.user_agent, '') ILIKE '%iOS%' THEN 'iOS'
        WHEN COALESCE(attempts.user_agent, '') ILIKE '%Linux%' THEN 'Linux'
        ELSE 'Unknown'
    END AS operating_system,
    CASE
        WHEN COALESCE(attempts.user_agent, '') ILIKE '%Edg/%' THEN 'Edge'
        WHEN COALESCE(attempts.user_agent, '') ILIKE '%Chrome/%' THEN 'Chrome'
        WHEN COALESCE(attempts.user_agent, '') ILIKE '%Firefox/%' THEN 'Firefox'
        WHEN COALESCE(attempts.user_agent, '') ILIKE '%Safari/%' THEN 'Safari'
        WHEN COALESCE(attempts.user_agent, '') = '' THEN 'Unknown'
        ELSE attempts.user_agent
    END AS browser,
    COALESCE(
        {$device},
        CASE
            WHEN COALESCE(attempts.user_agent, '') ~* 'iPad|Tablet|PlayBook|Silk|Kindle' THEN 'tablet'
            WHEN COALESCE(attempts.user_agent, '') ~* 'Android' AND COALESCE(attempts.user_agent, '') !~* 'Mobile' THEN 'tablet'
            WHEN COALESCE(attempts.user_agent, '') ~* 'Mobi|iPhone|iPod|Android|BlackBerry|Windows Phone' THEN 'mobile'
            ELSE 'website'
        END
    ) AS device_type,
    json_build_object(
        'ip_address', attempts.ip_address,
        'operating_system', CASE
            WHEN COALESCE(attempts.user_agent, '') ILIKE '%Windows NT 10%' THEN 'Windows 10/11'
            WHEN COALESCE(attempts.user_agent, '') ILIKE '%Windows%' THEN 'Windows'
            WHEN COALESCE(attempts.user_agent, '') ILIKE '%Mac OS X%' OR COALESCE(attempts.user_agent, '') ILIKE '%Macintosh%' THEN 'macOS'
            WHEN COALESCE(attempts.user_agent, '') ILIKE '%Android%' THEN 'Android'
            WHEN COALESCE(attempts.user_agent, '') ILIKE '%iPhone%' OR COALESCE(attempts.user_agent, '') ILIKE '%iPad%' OR COALESCE(attempts.user_agent, '') ILIKE '%iOS%' THEN 'iOS'
            WHEN COALESCE(attempts.user_agent, '') ILIKE '%Linux%' THEN 'Linux'
            ELSE 'Unknown'
        END,
        'browser', CASE
            WHEN COALESCE(attempts.user_agent, '') ILIKE '%Edg/%' THEN 'Edge'
            WHEN COALESCE(attempts.user_agent, '') ILIKE '%Chrome/%' THEN 'Chrome'
            WHEN COALESCE(attempts.user_agent, '') ILIKE '%Firefox/%' THEN 'Firefox'
            WHEN COALESCE(attempts.user_agent, '') ILIKE '%Safari/%' THEN 'Safari'
            WHEN COALESCE(attempts.user_agent, '') = '' THEN 'Unknown'
            ELSE attempts.user_agent
        END,
        'device_type', COALESCE(
            {$device},
            CASE
                WHEN COALESCE(attempts.user_agent, '') ~* 'iPad|Tablet|PlayBook|Silk|Kindle' THEN 'tablet'
                WHEN COALESCE(attempts.user_agent, '') ~* 'Android' AND COALESCE(attempts.user_agent, '') !~* 'Mobile' THEN 'tablet'
                WHEN COALESCE(attempts.user_agent, '') ~* 'Mobi|iPhone|iPod|Android|BlackBerry|Windows Phone' THEN 'mobile'
                ELSE 'website'
            END
        ),
        'user_agent', attempts.user_agent,
        'email', LOWER(TRIM(COALESCE(
            NULLIF(attempts.metadata->>'identifier', ''),
            NULLIF(attempts.metadata->>'email', ''),
            attempts.user_email,
            ''
        ))),
        'outcome', attempts.metadata->>'outcome',
        'reason', attempts.metadata->>'reason',
        'channel', attempts.metadata->>'channel',
        'attempts', attempts.metadata->>'attempts',
        'guard', {$guard},
        'country', {$country},
        'region', {$region},
        'city', {$city},
        'latitude', {$latitude},
        'longitude', {$longitude},
        'method', attempts.method,
        'path', attempts.path,
        'url', attempts.url,
        'route_name', attempts.route_name,
        'page_name', attempts.page_name,
        'action', attempts.action,
        'event_type', attempts.event_type,
        'description', attempts.description,
        'occurred_at', attempts.occurred_on
    ) AS details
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
{$loginJoin}
SQL;
    }
};
