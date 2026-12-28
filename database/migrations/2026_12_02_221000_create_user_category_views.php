<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** @var list<string> */
    private array $views = [
        'user_management_listing',
        'user_management_form',
        'user_level_options',
        'user_language_options',
        'user_position_options',
        'user_company_options',
        'user_activity_listing',
        'user_defaults_overview',
        'user_registration_listing',
        'user_block_log_listing',
        'user_presence_listing',
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach ($this->views as $name) {
            DB::statement('DROP VIEW IF EXISTS '.$name);
        }

        DB::statement($this->managementListing());
        DB::statement($this->managementForm());
        DB::statement($this->levelOptions());
        DB::statement($this->languageOptions());
        DB::statement($this->positionOptions());
        DB::statement($this->companyOptions());
        DB::statement($this->activityListing());
        DB::statement($this->defaultsOverview());
        DB::statement($this->registrationListing());
        DB::statement($this->blockLogListing());
        DB::statement($this->presenceListing());
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach (array_reverse($this->views) as $name) {
            DB::statement('DROP VIEW IF EXISTS '.$name);
        }
    }

    private function managementListing(): string
    {
        return <<<'SQL'
CREATE VIEW user_management_listing AS
SELECT
    u.id,
    u.uuid,
    u.name,
    u.email,
    u.job_title,
    u.role,
    u.avatar,
    u.account_status,
    u.level_id,
    l.uuid AS level_uuid,
    l.name AS level_name,
    u.language_id,
    lang.name AS language_name,
    lang.abbreviation AS language_abbreviation,
    u.microsoft_mailbox,
    (u.microsoft_client_secret IS NOT NULL AND u.microsoft_client_secret <> '') AS microsoft_secret_saved,
    u.last_login_device,
    u.created_at,
    u.last_login_at,
    u.deleted_at,
    DATE_FORMAT(u.date_of_birth, '%m/%d/%Y') AS date_of_birth_on,
    DATE_FORMAT(u.created_at, '%m/%d/%Y') AS created_on,
    DATE_FORMAT(u.last_login_at, '%m/%d/%Y %l:%i %p') AS last_login_on,
    cc.id AS client_company_id,
    cc.uuid AS client_company_uuid,
    cc.name AS client_company_name,
    cu.is_master AS client_company_is_master,
    (
        SELECT ue.email
        FROM user_emails ue
        WHERE ue.user_id = u.id AND ue.deleted_at IS NULL AND ue.is_primary = 1
        ORDER BY ue.id
        LIMIT 1
    ) AS primary_email,
    (
        SELECT up.phone
        FROM user_phones up
        WHERE up.user_id = u.id AND up.deleted_at IS NULL AND up.is_primary = 1
        ORDER BY up.id
        LIMIT 1
    ) AS primary_phone,
    (
        SELECT up.country
        FROM user_phones up
        WHERE up.user_id = u.id AND up.deleted_at IS NULL AND up.is_primary = 1
        ORDER BY up.id
        LIMIT 1
    ) AS primary_phone_country,
    (
        SELECT GROUP_CONCAT(ue.email SEPARATOR ' ')
        FROM user_emails ue
        WHERE ue.user_id = u.id AND ue.deleted_at IS NULL
    ) AS emails_text,
    (
        SELECT GROUP_CONCAT(up.phone SEPARATOR ' ')
        FROM user_phones up
        WHERE up.user_id = u.id AND up.deleted_at IS NULL
    ) AS phones_text,
    COALESCE((
        SELECT JSON_ARRAYAGG(JSON_OBJECT(
            'email', ue.email,
            'is_primary', IF(ue.is_primary = 1, CAST(TRUE AS JSON), CAST(FALSE AS JSON))
        ))
        FROM user_emails ue
        WHERE ue.user_id = u.id AND ue.deleted_at IS NULL
    ), JSON_ARRAY()) AS contact_emails,
    COALESCE((
        SELECT JSON_ARRAYAGG(JSON_OBJECT(
            'country', up.country,
            'phone', up.phone,
            'is_primary', IF(up.is_primary = 1, CAST(TRUE AS JSON), CAST(FALSE AS JSON))
        ))
        FROM user_phones up
        WHERE up.user_id = u.id AND up.deleted_at IS NULL
    ), JSON_ARRAY()) AS contact_phones,
    COALESCE((
        SELECT JSON_ARRAYAGG(JSON_OBJECT(
            'id', b.id,
            'user_id', b.user_id,
            'name', b.name,
            'email', b.email,
            'kind', b.kind,
            'source', b.source,
            'blocked_by', b.blocked_by,
            'reason', b.reason,
            'release_reason', b.release_reason,
            'attempts', b.attempts,
            'ip_address', b.ip_address,
            'user_agent', b.user_agent,
            'emails_sent', b.emails_sent,
            'blocked_at', DATE_FORMAT(b.blocked_at, '%m/%d/%Y %l:%i %p'),
            'released_at', DATE_FORMAT(b.released_at, '%m/%d/%Y %l:%i %p'),
            'released_by', b.released_by,
            'release_method', b.release_method
        ))
        FROM login_block_logs b
        WHERE b.user_id = u.id
    ), JSON_ARRAY()) AS block_logs,
    COALESCE(activity.recent_activity, JSON_ARRAY()) AS recent_activity
FROM users u
LEFT JOIN user_levels l ON l.id = u.level_id
LEFT JOIN languages lang ON lang.id = u.language_id
LEFT JOIN client_company_users cu ON cu.user_id = u.id
LEFT JOIN client_companies cc ON cc.id = cu.client_company_id
LEFT JOIN LATERAL (
    SELECT COALESCE(JSON_ARRAYAGG(JSON_OBJECT(
        'event', recent.event_type,
        'label', recent.label,
        'occurred_on', recent.occurred_on,
        'sort_at', recent.sort_at,
        'impersonator', recent.impersonator
    )), JSON_ARRAY()) AS recent_activity
    FROM (
        SELECT
            a.event_type,
            COALESCE(NULLIF(a.page_name, ''), NULLIF(a.action, ''), a.event_type) AS label,
            DATE_FORMAT(a.occurred_at, '%m/%d/%Y %l:%i %p') AS occurred_on,
            DATE_FORMAT(a.occurred_at, '%Y-%m-%d %H:%i:%s') AS sort_at,
            JSON_UNQUOTE(JSON_EXTRACT(a.metadata, '$.impersonator_name')) AS impersonator
        FROM user_activities a
        WHERE a.user_id = u.id
          AND (
            a.page_name IS NULL
            OR (
              a.page_name NOT LIKE '%Unread'
              AND a.page_name NOT LIKE '% Version'
              AND a.page_name NOT LIKE '%Reminders Due'
              AND a.page_name NOT LIKE '%Availability'
            )
          )
        ORDER BY a.occurred_at DESC, a.id DESC
        LIMIT 6
    ) recent
) activity ON TRUE
SQL;
    }

    private function managementForm(): string
    {
        return <<<'SQL'
CREATE VIEW user_management_form AS
SELECT
    u.id,
    u.uuid,
    u.name,
    u.email,
    u.job_title,
    u.role,
    u.avatar,
    u.account_status,
    u.level_id,
    l.uuid AS level_uuid,
    l.name AS level_name,
    l.permissions AS level_permissions,
    l.mobile_permissions AS level_mobile_permissions,
    u.language_id,
    lang.name AS language_name,
    lang.abbreviation AS language_abbreviation,
    u.permission_overrides,
    u.mobile_permission_overrides,
    u.microsoft_mailbox,
    u.microsoft_tenant_id,
    u.microsoft_client_id,
    u.microsoft_client_secret_id,
    (u.microsoft_client_secret IS NOT NULL AND u.microsoft_client_secret <> '') AS microsoft_secret_saved,
    DATE_FORMAT(u.date_of_birth, '%m/%d/%Y') AS date_of_birth_on,
    DATE_FORMAT(u.last_login_at, '%m/%d/%Y %l:%i %p') AS last_login_on,
    cc.uuid AS client_company_uuid,
    cc.name AS client_company_name,
    cu.is_master AS client_company_is_master,
    COALESCE((
        SELECT JSON_ARRAYAGG(JSON_OBJECT(
            'email', ue.email,
            'is_primary', IF(ue.is_primary = 1, CAST(TRUE AS JSON), CAST(FALSE AS JSON))
        ))
        FROM user_emails ue
        WHERE ue.user_id = u.id AND ue.deleted_at IS NULL
    ), JSON_ARRAY()) AS contact_emails,
    COALESCE((
        SELECT JSON_ARRAYAGG(JSON_OBJECT(
            'country', up.country,
            'phone', up.phone,
            'is_primary', IF(up.is_primary = 1, CAST(TRUE AS JSON), CAST(FALSE AS JSON))
        ))
        FROM user_phones up
        WHERE up.user_id = u.id AND up.deleted_at IS NULL
    ), JSON_ARRAY()) AS contact_phones,
    COALESCE((
        SELECT JSON_ARRAYAGG(JSON_OBJECT(
            'uuid', mu.uuid,
            'name', mu.name,
            'email', mu.email,
            'is_master', IF(mcu.is_master = 1, CAST(TRUE AS JSON), CAST(FALSE AS JSON)),
            'last_login_on', DATE_FORMAT(mu.last_login_at, '%m/%d/%Y %l:%i %p'),
            'is_current', IF(mu.id = u.id, CAST(TRUE AS JSON), CAST(FALSE AS JSON)),
            'role', CASE
                WHEN mcu.is_master = 1 THEN 'master'
                WHEN ml.name = 'Client Manager' THEN 'manager'
                WHEN ml.name IN ('Super Admin', 'Super Administrator', 'Superadmin', 'Super-Admin') THEN 'manager'
                WHEN JSON_EXTRACT(COALESCE(mu.permission_overrides, JSON_OBJECT()), '$."manage-client-team"') = TRUE THEN 'manager'
                WHEN JSON_EXTRACT(COALESCE(ml.permissions, JSON_OBJECT()), '$."manage-client-team"') = TRUE THEN 'manager'
                ELSE 'viewer'
            END
        ))
        FROM client_company_users mcu
        INNER JOIN users mu ON mu.id = mcu.user_id AND mu.deleted_at IS NULL
        LEFT JOIN user_levels ml ON ml.id = mu.level_id
        WHERE mcu.client_company_id = cu.client_company_id
    ), JSON_ARRAY()) AS client_company_members
FROM users u
LEFT JOIN user_levels l ON l.id = u.level_id
LEFT JOIN languages lang ON lang.id = u.language_id
LEFT JOIN client_company_users cu ON cu.user_id = u.id
LEFT JOIN client_companies cc ON cc.id = cu.client_company_id
WHERE u.deleted_at IS NULL
SQL;
    }

    private function levelOptions(): string
    {
        return <<<'SQL'
CREATE VIEW user_level_options AS
SELECT
    l.id,
    l.uuid,
    l.name,
    l.permissions,
    l.mobile_permissions,
    (
        SELECT COUNT(*)
        FROM users u
        WHERE u.level_id = l.id AND u.deleted_at IS NULL
    ) AS users_count,
    COALESCE((
        SELECT JSON_ARRAYAGG(JSON_OBJECT(
            'id', u.id,
            'uuid', u.uuid,
            'name', u.name,
            'email', u.email
        ))
        FROM users u
        WHERE u.level_id = l.id AND u.deleted_at IS NULL
    ), JSON_ARRAY()) AS users
FROM user_levels l
SQL;
    }

    private function languageOptions(): string
    {
        return <<<'SQL'
CREATE VIEW user_language_options AS
SELECT id, uuid, name, abbreviation
FROM languages
SQL;
    }

    private function positionOptions(): string
    {
        return <<<'SQL'
CREATE VIEW user_position_options AS
SELECT name FROM professions WHERE name IS NOT NULL AND name <> ''
UNION
SELECT job_title AS name FROM users WHERE deleted_at IS NULL AND job_title IS NOT NULL AND job_title <> ''
UNION
SELECT job_title AS name FROM employees WHERE job_title IS NOT NULL AND job_title <> ''
SQL;
    }

    private function companyOptions(): string
    {
        return <<<'SQL'
CREATE VIEW user_company_options AS
SELECT uuid, name, 'client' AS source
FROM client_companies
UNION ALL
SELECT CONCAT('directory:', uuid) AS uuid, name, 'directory' AS source
FROM contact_companies
WHERE is_active = 1
  AND NOT EXISTS (
      SELECT 1 FROM client_companies WHERE client_companies.contact_company_id = contact_companies.id
  )
SQL;
    }

    private function activityListing(): string
    {
        return <<<'SQL'
CREATE VIEW user_activity_listing AS
SELECT
    a.id,
    'live' AS source,
    a.user_id,
    u.name AS user_name,
    u.email AS user_email,
    DATE_FORMAT(u.last_login_at, '%m/%d/%Y %l:%i %p') AS user_last_login_on,
    a.event_type,
    a.action,
    a.page_name,
    a.description,
    a.subject_type,
    SUBSTRING_INDEX(a.subject_type, '\\', -1) AS subject_name,
    a.subject_id,
    a.route_name,
    a.method,
    a.path,
    a.url,
    a.ip_address,
    a.user_agent,
    a.metadata,
    a.occurred_at,
    DATE_FORMAT(a.occurred_at, '%m/%d/%Y %l:%i %p') AS occurred_on
FROM user_activities a
LEFT JOIN users u ON u.id = a.user_id
UNION ALL
SELECT
    ar.id,
    'archive' AS source,
    ar.user_id,
    u.name AS user_name,
    u.email AS user_email,
    DATE_FORMAT(u.last_login_at, '%m/%d/%Y %l:%i %p') AS user_last_login_on,
    ar.event_type,
    ar.action,
    ar.page_name,
    ar.description,
    ar.subject_type,
    SUBSTRING_INDEX(ar.subject_type, '\\', -1) AS subject_name,
    ar.subject_id,
    ar.route_name,
    ar.method,
    ar.path,
    ar.url,
    ar.ip_address,
    ar.user_agent,
    ar.metadata,
    ar.occurred_at,
    DATE_FORMAT(ar.occurred_at, '%m/%d/%Y %l:%i %p') AS occurred_on
FROM user_activity_archives ar
LEFT JOIN users u ON u.id = ar.user_id
SQL;
    }

    private function defaultsOverview(): string
    {
        return <<<'SQL'
CREATE VIEW user_defaults_overview AS
SELECT
    CAST(level_setting.value AS UNSIGNED) AS level_id,
    levels.name AS level_name,
    CAST(language_setting.value AS UNSIGNED) AS language_id,
    languages.name AS language_name
FROM (SELECT 1 AS anchor) anchor
LEFT JOIN app_settings level_setting ON level_setting.`key` = 'user_defaults.level_id'
LEFT JOIN user_levels levels ON levels.id = CAST(level_setting.value AS UNSIGNED)
LEFT JOIN app_settings language_setting ON language_setting.`key` = 'user_defaults.language_id'
LEFT JOIN languages ON languages.id = CAST(language_setting.value AS UNSIGNED)
SQL;
    }

    private function registrationListing(): string
    {
        return <<<'SQL'
CREATE VIEW user_registration_listing AS
SELECT
    r.id,
    r.name,
    r.email,
    r.status,
    r.role,
    r.level_id,
    l.name AS level_name,
    r.ip_address,
    r.expires_at,
    r.created_at,
    DATE_FORMAT(r.created_at, '%m/%d/%Y %l:%i %p') AS requested_on,
    DATE_FORMAT(r.expires_at, '%m/%d/%Y %l:%i %p') AS expires_on
FROM registration_requests r
LEFT JOIN user_levels l ON l.id = r.level_id
WHERE r.status <> 'completed'
SQL;
    }

    private function blockLogListing(): string
    {
        return <<<'SQL'
CREATE VIEW user_block_log_listing AS
SELECT
    b.id,
    b.user_id,
    b.name,
    b.email,
    b.kind,
    b.source,
    b.blocked_by,
    b.reason,
    b.release_reason,
    b.attempts,
    b.ip_address,
    b.user_agent,
    b.emails_sent,
    b.released_by,
    b.release_method,
    b.blocked_at AS blocked_sort,
    u.account_status,
    u.role,
    u.deleted_at,
    l.name AS level_name,
    DATE_FORMAT(b.blocked_at, '%m/%d/%Y %l:%i %p') AS blocked_at,
    DATE_FORMAT(b.released_at, '%m/%d/%Y %l:%i %p') AS released_at
FROM login_block_logs b
LEFT JOIN users u ON u.id = b.user_id
LEFT JOIN user_levels l ON l.id = u.level_id
SQL;
    }

    private function presenceListing(): string
    {
        return <<<'SQL'
CREATE VIEW user_presence_listing AS
SELECT
    u.id,
    u.uuid,
    u.name,
    l.name AS level_name,
    u.last_login_at,
    u.last_seen_at,
    u.last_logout_at,
    u.last_seen_device,
    u.last_login_device,
    DATE_FORMAT(u.last_login_at, '%m/%d/%Y %l:%i %p') AS logged_in_on,
    DATE_FORMAT(u.last_seen_at, '%m/%d/%Y %l:%i %p') AS last_seen_on,
    DATE_FORMAT(u.last_logout_at, '%m/%d/%Y %l:%i %p') AS last_logout_on,
    COALESCE((
        SELECT JSON_ARRAYAGG(JSON_OBJECT(
            'device', d.device,
            'last_seen_at', DATE_FORMAT(d.last_seen_at, '%Y-%m-%d %H:%i:%s'),
            'logged_out_at', DATE_FORMAT(d.logged_out_at, '%Y-%m-%d %H:%i:%s'),
            'last_seen_on', DATE_FORMAT(d.last_seen_at, '%m/%d/%Y %l:%i %p')
        ))
        FROM user_presence_devices d
        WHERE d.user_id = u.id
    ), JSON_ARRAY()) AS devices
FROM users u
LEFT JOIN user_levels l ON l.id = u.level_id
WHERE u.deleted_at IS NULL
SQL;
    }
};
