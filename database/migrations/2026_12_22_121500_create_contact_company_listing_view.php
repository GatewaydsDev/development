<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Server: php artisan migrate --path=database/migrations/2026_12_22_121500_create_contact_company_listing_view.php --force
     *
     * Company listing with one-to-many phones, emails, addresses, contacts, employees, and skills as JSON.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql' || ! Schema::hasTable('contact_companies')) {
            return;
        }

        DB::statement('DROP VIEW IF EXISTS contact_company_listing');
        DB::statement($this->pgsqlViewSql());
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('DROP VIEW IF EXISTS contact_company_listing');
    }

    private function pgsqlViewSql(): string
    {
        return <<<'SQL'
CREATE VIEW contact_company_listing AS
SELECT
    c.id,
    c.uuid,
    c.name,
    c.website,
    c.address_line_1,
    c.address_line_2,
    c.city,
    c.state,
    c.postal_code,
    c.country,
    c.notes,
    c.is_active,
    c.is_client,
    c.company_type,
    c.client_portal_enabled,
    c.is_nda,
    c.nda_notes,
    c.created_at,
    c.updated_at,
    to_char(c.created_at, 'MM/DD/YYYY') AS created_on,
    to_char(c.updated_at, 'MM/DD/YYYY') AS updated_on,
    to_char(c.nda_signed_at, 'MM/DD/YYYY') AS nda_signed_on,
    to_char(c.nda_expires_at, 'MM/DD/YYYY') AS nda_expires_on,
    (
        SELECT COUNT(*)
        FROM contact_directory_contacts ct
        WHERE ct.company_id = c.id
          AND ct.deleted_at IS NULL
    ) AS contacts_count,
    COALESCE((
        SELECT json_agg(json_build_object(
            'id', ct.id,
            'uuid', ct.uuid,
            'name', TRIM(CONCAT(COALESCE(ct.first_name, ''), ' ', COALESCE(ct.last_name, ''))),
            'job_title', ct.job_title,
            'created_on', to_char(ct.created_at, 'MM/DD/YYYY')
        ) ORDER BY ct.id)
        FROM contact_directory_contacts ct
        WHERE ct.company_id = c.id
          AND ct.deleted_at IS NULL
    ), '[]'::json) AS contacts,
    COALESCE((
        SELECT json_agg(json_build_object(
            'id', p.id,
            'phone_number', p.phone_number,
            'country', p.country,
            'label', p.label,
            'extension', p.extension,
            'is_primary', p.is_primary
        ) ORDER BY p.id)
        FROM contact_company_phone_numbers p
        WHERE p.company_id = c.id
    ), '[]'::json) AS phone_numbers,
    (
        SELECT json_build_object(
            'id', p.id,
            'phone_number', p.phone_number,
            'country', p.country,
            'extension', p.extension
        )
        FROM contact_company_phone_numbers p
        WHERE p.company_id = c.id
          AND p.is_primary = true
        ORDER BY p.id
        LIMIT 1
    ) AS primary_phone,
    COALESCE((
        SELECT json_agg(json_build_object(
            'id', e.id,
            'email_address', e.email_address,
            'label', e.label,
            'is_primary', e.is_primary
        ) ORDER BY e.id)
        FROM contact_company_email_addresses e
        WHERE e.company_id = c.id
    ), '[]'::json) AS email_addresses,
    (
        SELECT json_build_object(
            'id', e.id,
            'email_address', e.email_address
        )
        FROM contact_company_email_addresses e
        WHERE e.company_id = c.id
          AND e.is_primary = true
        ORDER BY e.id
        LIMIT 1
    ) AS primary_email,
    COALESCE((
        SELECT json_agg(json_build_object(
            'id', a.id,
            'address_line_1', a.address_line_1,
            'address_line_2', a.address_line_2,
            'city', a.city,
            'state', a.state,
            'postal_code', a.postal_code,
            'country', a.country,
            'is_headquarters', a.is_headquarters
        ) ORDER BY a.id)
        FROM contact_company_addresses a
        WHERE a.company_id = c.id
    ), '[]'::json) AS addresses,
    (
        SELECT json_build_object(
            'id', a.id,
            'address_line_1', a.address_line_1,
            'address_line_2', a.address_line_2,
            'city', a.city,
            'state', a.state,
            'postal_code', a.postal_code,
            'country', a.country
        )
        FROM contact_company_addresses a
        WHERE a.company_id = c.id
          AND a.is_headquarters = true
        ORDER BY a.id
        LIMIT 1
    ) AS headquarters,
    COALESCE((
        SELECT json_agg(employee_rows.payload ORDER BY employee_rows.kind, employee_rows.sort_id)
        FROM (
            SELECT
                0 AS kind,
                e.id AS sort_id,
                json_build_object(
                    'id', e.id,
                    'uuid', e.uuid,
                    'name', COALESCE(NULLIF(TRIM(portal.name), ''), TRIM(CONCAT(COALESCE(e.first_name, ''), ' ', COALESCE(e.last_name, '')))),
                    'email', LOWER(TRIM(COALESCE(portal.email, e.email, ''))),
                    'level_name', portal.level_name,
                    'hire_date', to_char(e.hire_date, 'MM/DD/YYYY'),
                    'date_of_birth', to_char(e.date_of_birth, 'MM/DD/YYYY'),
                    'created_on', to_char(e.created_at, 'MM/DD/YYYY'),
                    'skills', COALESCE((
                        SELECT json_agg(json_build_object(
                            'id', s.id,
                            'name', s.name
                        ) ORDER BY s.id)
                        FROM employee_skill es
                        INNER JOIN skills s ON s.id = es.skill_id
                        WHERE es.employee_id = e.id
                    ), '[]'::json)
                ) AS payload
            FROM employees e
            LEFT JOIN LATERAL (
                SELECT
                    u.name,
                    u.email,
                    l.name AS level_name
                FROM client_companies cc
                INNER JOIN client_company_users ccu ON ccu.client_company_id = cc.id
                INNER JOIN users u ON u.id = ccu.user_id AND u.deleted_at IS NULL
                LEFT JOIN user_levels l ON l.id = u.level_id
                WHERE cc.contact_company_id = c.id
                  AND (
                    (e.user_id IS NOT NULL AND u.id = e.user_id)
                    OR LOWER(TRIM(u.email)) = LOWER(TRIM(e.email))
                  )
                ORDER BY CASE WHEN e.user_id IS NOT NULL AND u.id = e.user_id THEN 0 ELSE 1 END, u.id
                LIMIT 1
            ) portal ON true
            WHERE e.contact_company_id = c.id
              AND (
                c.is_client = true
                OR c.company_type = 'client'
                OR EXISTS (
                    SELECT 1
                    FROM client_companies client_flag
                    WHERE client_flag.contact_company_id = c.id
                )
              )

            UNION ALL

            SELECT
                1 AS kind,
                u.id AS sort_id,
                json_build_object(
                    'id', u.id,
                    'uuid', u.uuid,
                    'name', u.name,
                    'email', LOWER(TRIM(u.email)),
                    'level_name', l.name,
                    'hire_date', NULL,
                    'date_of_birth', to_char(u.date_of_birth, 'MM/DD/YYYY'),
                    'created_on', to_char(u.created_at, 'MM/DD/YYYY'),
                    'skills', '[]'::json
                ) AS payload
            FROM client_companies cc
            INNER JOIN client_company_users ccu ON ccu.client_company_id = cc.id
            INNER JOIN users u ON u.id = ccu.user_id AND u.deleted_at IS NULL
            LEFT JOIN user_levels l ON l.id = u.level_id
            WHERE cc.contact_company_id = c.id
              AND (
                c.is_client = true
                OR c.company_type = 'client'
                OR EXISTS (
                    SELECT 1
                    FROM client_companies client_flag
                    WHERE client_flag.contact_company_id = c.id
                )
              )
              AND NOT EXISTS (
                SELECT 1
                FROM employees e
                WHERE e.contact_company_id = c.id
                  AND (
                    e.user_id = u.id
                    OR LOWER(TRIM(e.email)) = LOWER(TRIM(u.email))
                  )
              )
        ) employee_rows
    ), '[]'::json) AS employees
FROM contact_companies c
WHERE c.deleted_at IS NULL
SQL;
    }
};
