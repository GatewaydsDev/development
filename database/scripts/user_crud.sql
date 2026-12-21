-- User CRUD objects for PostgreSQL.
-- pType: 1 = insert, 2 = update, 3 = delete or archive.
-- pPayload is a JSON object with the user row and one-to-many collections.
-- User information is stored encrypted with pgcrypto and decrypted by v_user_information.
--
-- Set the key for the current session before querying the view:
--   SELECT set_config('app.encryption_key', 'your-secret-key', false);

CREATE EXTENSION IF NOT EXISTS pgcrypto;

CREATE TABLE IF NOT EXISTS user_secure_records (
    user_id BIGINT PRIMARY KEY REFERENCES users (id) ON DELETE CASCADE,
    payload BYTEA NOT NULL,
    is_deleted BOOLEAN NOT NULL DEFAULT FALSE,
    updated_at TIMESTAMP NOT NULL DEFAULT NOW()
);

CREATE OR REPLACE FUNCTION user_encryption_key(p_encryption_key TEXT DEFAULT NULL)
RETURNS TEXT
LANGUAGE plpgsql
STABLE
AS $$
DECLARE
    v_key TEXT;
BEGIN
    v_key := NULLIF(btrim(COALESCE(p_encryption_key, '')), '');

    IF v_key IS NULL THEN
        v_key := NULLIF(btrim(COALESCE(current_setting('app.encryption_key', true), '')), '');
    END IF;

    IF v_key IS NULL THEN
        RAISE EXCEPTION 'Encryption key is required. Set app.encryption_key before saving or reading user information.';
    END IF;

    RETURN v_key;
END;
$$;

CREATE OR REPLACE FUNCTION user_encrypt(p_value TEXT, p_encryption_key TEXT DEFAULT NULL)
RETURNS BYTEA
LANGUAGE sql
VOLATILE
AS $$
    SELECT CASE
        WHEN p_value IS NULL THEN NULL
        ELSE pgp_sym_encrypt(p_value, user_encryption_key(p_encryption_key))
    END;
$$;

CREATE OR REPLACE FUNCTION user_decrypt(p_value BYTEA, p_encryption_key TEXT DEFAULT NULL)
RETURNS TEXT
LANGUAGE sql
STABLE
AS $$
    SELECT CASE
        WHEN p_value IS NULL THEN NULL
        ELSE pgp_sym_decrypt(p_value, user_encryption_key(p_encryption_key))
    END;
$$;

CREATE OR REPLACE FUNCTION user_parse_date(p_value TEXT)
RETURNS DATE
LANGUAGE plpgsql
IMMUTABLE
AS $$
DECLARE
    v_value TEXT;
BEGIN
    v_value := NULLIF(btrim(COALESCE(p_value, '')), '');

    IF v_value IS NULL THEN
        RETURN NULL;
    END IF;

    IF v_value ~ '^\d{2}/\d{2}/\d{4}$' THEN
        RETURN to_date(v_value, 'MM/DD/YYYY');
    END IF;

    IF v_value ~ '^\d{4}-\d{2}-\d{2}' THEN
        RETURN v_value::DATE;
    END IF;

    RAISE EXCEPTION 'Date must use MM/DD/YYYY.';
END;
$$;

CREATE OR REPLACE FUNCTION user_format_date(p_value DATE)
RETURNS TEXT
LANGUAGE sql
IMMUTABLE
AS $$
    SELECT CASE WHEN p_value IS NULL THEN NULL ELSE to_char(p_value, 'MM/DD/YYYY') END;
$$;

CREATE OR REPLACE FUNCTION user_format_timestamp(p_value TIMESTAMP)
RETURNS TEXT
LANGUAGE sql
IMMUTABLE
AS $$
    SELECT CASE WHEN p_value IS NULL THEN NULL ELSE to_char(p_value, 'MM/DD/YYYY HH12:MI AM') END;
$$;

CREATE OR REPLACE FUNCTION user_json_bool(p_value JSONB)
RETURNS BOOLEAN
LANGUAGE sql
IMMUTABLE
AS $$
    SELECT CASE
        WHEN p_value IS NULL OR jsonb_typeof(p_value) = 'null' THEN FALSE
        WHEN jsonb_typeof(p_value) = 'boolean' THEN (p_value #>> '{}')::BOOLEAN
        WHEN lower(p_value #>> '{}') IN ('1', 'true', 't', 'yes') THEN TRUE
        ELSE FALSE
    END;
$$;

CREATE OR REPLACE FUNCTION user_information_json(p_user_id BIGINT)
RETURNS JSONB
LANGUAGE plpgsql
STABLE
AS $$
DECLARE
    v_info JSONB;
BEGIN
    SELECT jsonb_build_object(
        'id', u.id,
        'uuid', u.uuid,
        'name', u.name,
        'email', u.email,
        'job_title', u.job_title,
        'profile_title', u.profile_title,
        'role', u.role,
        'avatar', u.avatar,
        'account_status', u.account_status,
        'level_id', u.level_id,
        'level_uuid', l.uuid,
        'level_name', l.name,
        'level_scope', l.scope,
        'level_permissions', l.permissions,
        'level_mobile_permissions', l.mobile_permissions,
        'language_id', u.language_id,
        'language_name', lang.name,
        'language_abbreviation', lang.abbreviation,
        'permission_overrides', u.permission_overrides,
        'mobile_permission_overrides', u.mobile_permission_overrides,
        'company_name', u.company_name,
        'contact_company_id', u.contact_company_id,
        'contact_company_name', company.name,
        'employee_id', u.employee_id,
        'employee_uuid', emp.uuid,
        'employee_name', TRIM(CONCAT(COALESCE(emp.first_name, ''), ' ', COALESCE(emp.last_name, ''))),
        'timezone', u.timezone,
        'microsoft_mailbox', u.microsoft_mailbox,
        'microsoft_tenant_id', u.microsoft_tenant_id,
        'microsoft_client_id', u.microsoft_client_id,
        'microsoft_client_secret_id', u.microsoft_client_secret_id,
        'microsoft_secret_saved', (u.microsoft_client_secret IS NOT NULL AND u.microsoft_client_secret <> ''),
        'two_factor_enabled', u.two_factor_enabled,
        'last_login_device', u.last_login_device,
        'deleted_at', u.deleted_at,
        'date_of_birth', u.date_of_birth,
        'date_of_birth_on', user_format_date(u.date_of_birth),
        'created_on', user_format_timestamp(u.created_at),
        'updated_on', user_format_timestamp(u.updated_at),
        'last_login_on', user_format_timestamp(u.last_login_at),
        'last_seen_on', user_format_timestamp(u.last_seen_at),
        'email_verified_on', user_format_timestamp(u.email_verified_at),
        'client_company_id', cc.id,
        'client_company_uuid', cc.uuid,
        'client_company_name', cc.name,
        'client_company_is_master', cu.is_master,
        'client_all_projects', cu.all_projects
    ) || jsonb_build_object(
        'primary_email', (
            SELECT ue.email
            FROM user_emails ue
            WHERE ue.user_id = u.id AND ue.deleted_at IS NULL AND ue.is_primary = TRUE
            ORDER BY ue.id
            LIMIT 1
        ),
        'primary_phone', (
            SELECT up.phone
            FROM user_phones up
            WHERE up.user_id = u.id AND up.deleted_at IS NULL AND up.is_primary = TRUE
            ORDER BY up.id
            LIMIT 1
        ),
        'primary_phone_country', (
            SELECT up.country
            FROM user_phones up
            WHERE up.user_id = u.id AND up.deleted_at IS NULL AND up.is_primary = TRUE
            ORDER BY up.id
            LIMIT 1
        ),
        'contact_emails', COALESCE((
            SELECT jsonb_agg(jsonb_build_object(
                'id', ue.id,
                'email', ue.email,
                'is_primary', ue.is_primary,
                'is_two_factor', ue.is_two_factor,
                'created_on', user_format_timestamp(ue.created_at)
            ) ORDER BY ue.is_primary DESC, ue.id)
            FROM user_emails ue
            WHERE ue.user_id = u.id AND ue.deleted_at IS NULL
        ), '[]'::jsonb),
        'contact_phones', COALESCE((
            SELECT jsonb_agg(jsonb_build_object(
                'id', up.id,
                'country', up.country,
                'phone', up.phone,
                'is_primary', up.is_primary,
                'created_on', user_format_timestamp(up.created_at)
            ) ORDER BY up.is_primary DESC, up.id)
            FROM user_phones up
            WHERE up.user_id = u.id AND up.deleted_at IS NULL
        ), '[]'::jsonb),
        'memberships', COALESCE((
            SELECT jsonb_agg(jsonb_build_object(
                'id', m.id,
                'user_level_id', m.user_level_id,
                'level_name', ml.name,
                'company_id', m.company_id,
                'client_company_id', m.client_company_id,
                'is_default', m.is_default,
                'is_active', m.is_active
            ) ORDER BY m.is_default DESC, m.id)
            FROM user_company_memberships m
            LEFT JOIN user_levels ml ON ml.id = m.user_level_id
            WHERE m.user_id = u.id
        ), '[]'::jsonb),
        'additional_levels', COALESCE((
            SELECT jsonb_agg(jsonb_build_object(
                'id', extra.user_level_id,
                'name', extra_level.name
            ) ORDER BY extra_level.name)
            FROM user_company_memberships extra
            LEFT JOIN user_levels extra_level ON extra_level.id = extra.user_level_id
            WHERE extra.user_id = u.id
              AND extra.is_active = TRUE
              AND extra.is_default = FALSE
        ), '[]'::jsonb),
        'client_company_members', COALESCE((
            SELECT jsonb_agg(jsonb_build_object(
                'uuid', mu.uuid,
                'name', mu.name,
                'email', mu.email,
                'is_master', mcu.is_master,
                'last_login_on', user_format_timestamp(mu.last_login_at),
                'is_current', mu.id = u.id,
                'role', CASE
                    WHEN mcu.is_master THEN 'master'
                    WHEN ml.name IN ('Client Admin', 'Client Administrator', 'Client Manager', 'Client Coordinator') THEN 'manager'
                    ELSE 'viewer'
                END
            ) ORDER BY mu.name)
            FROM client_company_users mcu
            INNER JOIN users mu ON mu.id = mcu.user_id AND mu.deleted_at IS NULL
            LEFT JOIN user_levels ml ON ml.id = mu.level_id
            WHERE mcu.client_company_id = cu.client_company_id
        ), '[]'::jsonb)
    )
    INTO v_info
    FROM users u
    LEFT JOIN user_levels l ON l.id = u.level_id
    LEFT JOIN languages lang ON lang.id = u.language_id
    LEFT JOIN contact_companies company ON company.id = u.contact_company_id
    LEFT JOIN employees emp ON emp.id = u.employee_id
    LEFT JOIN client_company_users cu ON cu.user_id = u.id
    LEFT JOIN client_companies cc ON cc.id = cu.client_company_id
    WHERE u.id = p_user_id;

    RETURN v_info;
END;
$$;

CREATE OR REPLACE FUNCTION user_secure_store(p_user_id BIGINT, p_encryption_key TEXT DEFAULT NULL)
RETURNS VOID
LANGUAGE plpgsql
AS $$
DECLARE
    v_info JSONB;
BEGIN
    v_info := user_information_json(p_user_id);

    IF v_info IS NULL THEN
        RAISE EXCEPTION 'User % was not found.', p_user_id;
    END IF;

    INSERT INTO user_secure_records (user_id, payload, is_deleted, updated_at)
    VALUES (
        p_user_id,
        user_encrypt(v_info::TEXT, p_encryption_key),
        COALESCE((v_info ->> 'deleted_at') IS NOT NULL, FALSE),
        NOW()
    )
    ON CONFLICT (user_id) DO UPDATE
    SET
        payload = EXCLUDED.payload,
        is_deleted = EXCLUDED.is_deleted,
        updated_at = NOW();
END;
$$;

CREATE OR REPLACE FUNCTION user_secure_backfill(p_encryption_key TEXT DEFAULT NULL)
RETURNS INTEGER
LANGUAGE plpgsql
AS $$
DECLARE
    v_id BIGINT;
    v_count INTEGER := 0;
BEGIN
    FOR v_id IN SELECT id FROM users ORDER BY id
    LOOP
        PERFORM user_secure_store(v_id, p_encryption_key);
        v_count := v_count + 1;
    END LOOP;

    RETURN v_count;
END;
$$;

DROP VIEW IF EXISTS v_user_information;
DROP PROCEDURE IF EXISTS sp_manage_user(INTEGER, BIGINT, JSONB);

CREATE OR REPLACE PROCEDURE sp_manage_user(
    IN "pType" INTEGER,
    INOUT "pId" BIGINT,
    IN "pPayload" JSONB
)
LANGUAGE plpgsql
AS $$
DECLARE
    v_payload JSONB;
    v_name TEXT;
    v_email TEXT;
    v_password TEXT;
    v_level_id BIGINT;
    v_role TEXT;
    v_item JSONB;
    v_email_value TEXT;
    v_phone_value TEXT;
    v_level_item BIGINT;
    v_company_id BIGINT;
    v_client_company_id BIGINT;
    v_employee_id BIGINT;
    v_internal_company_id BIGINT;
    v_now TIMESTAMP := NOW();
BEGIN
    IF "pType" IS NULL OR "pType" NOT IN (1, 2, 3) THEN
        RAISE EXCEPTION 'pType must be 1 (insert), 2 (update), or 3 (delete or archive).';
    END IF;

    PERFORM user_encryption_key();
    v_payload := COALESCE("pPayload", '{}'::JSONB);

    IF "pType" = 3 THEN
        IF "pId" IS NULL THEN
            RAISE EXCEPTION 'pId is required when pType is 3 (delete or archive).';
        END IF;

        IF NOT EXISTS (SELECT 1 FROM users WHERE id = "pId") THEN
            RAISE EXCEPTION 'User % was not found.', "pId";
        END IF;

        UPDATE user_emails
        SET deleted_at = v_now, updated_at = v_now
        WHERE user_id = "pId" AND deleted_at IS NULL;

        UPDATE user_phones
        SET deleted_at = v_now, updated_at = v_now
        WHERE user_id = "pId" AND deleted_at IS NULL;

        IF to_regclass('public.employees') IS NOT NULL THEN
            UPDATE employees
            SET employment_status = 'inactive', updated_at = v_now
            WHERE user_id = "pId" OR id = (SELECT employee_id FROM users WHERE id = "pId");
        END IF;

        IF to_regclass('public.personal_access_tokens') IS NOT NULL THEN
            DELETE FROM personal_access_tokens
            WHERE tokenable_type LIKE '%User' AND tokenable_id = "pId";
        END IF;

        UPDATE users
        SET deleted_at = v_now, updated_at = v_now
        WHERE id = "pId";

        PERFORM user_secure_store("pId");
        RETURN;
    END IF;

    v_name := NULLIF(btrim(COALESCE(v_payload ->> 'name', '')), '');
    v_email := NULLIF(lower(btrim(COALESCE(v_payload ->> 'email', ''))), '');
    v_password := NULLIF(v_payload ->> 'password', '');
    v_level_id := NULLIF(v_payload ->> 'level_id', '')::BIGINT;
    v_role := NULLIF(btrim(COALESCE(v_payload ->> 'role', '')), '');
    v_employee_id := NULLIF(v_payload ->> 'employee_id', '')::BIGINT;
    v_client_company_id := NULLIF(v_payload ->> 'client_company_id', '')::BIGINT;
    v_company_id := NULLIF(v_payload ->> 'contact_company_id', '')::BIGINT;

    IF v_name IS NULL THEN
        RAISE EXCEPTION 'User name is required.';
    END IF;

    IF v_email IS NULL THEN
        RAISE EXCEPTION 'User email is required.';
    END IF;

    IF v_level_id IS NULL THEN
        RAISE EXCEPTION 'User level is required.';
    END IF;

    IF "pType" = 1 AND v_password IS NULL THEN
        RAISE EXCEPTION 'Password is required when pType is 1 (insert).';
    END IF;

    IF EXISTS (
        SELECT 1
        FROM users
        WHERE lower(email) = v_email
          AND ("pId" IS NULL OR id <> "pId")
    ) THEN
        RAISE EXCEPTION 'That email is already in use.';
    END IF;

    IF "pType" = 1 THEN
        INSERT INTO users (
            uuid,
            name,
            email,
            password,
            role,
            level_id,
            language_id,
            job_title,
            company_name,
            contact_company_id,
            date_of_birth,
            timezone,
            avatar,
            employee_id,
            permission_overrides,
            mobile_permission_overrides,
            microsoft_mailbox,
            microsoft_tenant_id,
            microsoft_client_id,
            microsoft_client_secret,
            microsoft_client_secret_id,
            account_status,
            email_verified_at,
            created_at,
            updated_at
        ) VALUES (
            COALESCE(NULLIF(v_payload ->> 'uuid', '')::UUID, gen_random_uuid()),
            v_name,
            v_email,
            v_password,
            COALESCE(v_role, 'user'),
            v_level_id,
            NULLIF(v_payload ->> 'language_id', '')::BIGINT,
            NULLIF(btrim(COALESCE(v_payload ->> 'job_title', '')), ''),
            NULLIF(btrim(COALESCE(v_payload ->> 'company_name', '')), ''),
            v_company_id,
            user_parse_date(v_payload ->> 'date_of_birth'),
            NULLIF(btrim(COALESCE(v_payload ->> 'timezone', '')), ''),
            NULLIF(v_payload ->> 'avatar', ''),
            v_employee_id,
            CASE WHEN v_payload ? 'permission_overrides' THEN (v_payload -> 'permission_overrides')::JSON ELSE NULL END,
            CASE WHEN v_payload ? 'mobile_permission_overrides' THEN (v_payload -> 'mobile_permission_overrides')::JSON ELSE NULL END,
            NULLIF(v_payload ->> 'microsoft_mailbox', ''),
            NULLIF(v_payload ->> 'microsoft_tenant_id', '')::UUID,
            NULLIF(v_payload ->> 'microsoft_client_id', '')::UUID,
            NULLIF(v_payload ->> 'microsoft_client_secret', ''),
            NULLIF(v_payload ->> 'microsoft_client_secret_id', '')::UUID,
            COALESCE(NULLIF(v_payload ->> 'account_status', ''), 'active'),
            v_now,
            v_now,
            v_now
        )
        RETURNING id INTO "pId";
    ELSE
        IF "pId" IS NULL THEN
            RAISE EXCEPTION 'pId is required when pType is 2 (update).';
        END IF;

        IF NOT EXISTS (SELECT 1 FROM users WHERE id = "pId" AND deleted_at IS NULL) THEN
            RAISE EXCEPTION 'User % was not found.', "pId";
        END IF;

        UPDATE users
        SET
            name = v_name,
            email = v_email,
            password = COALESCE(v_password, password),
            role = COALESCE(v_role, role),
            level_id = v_level_id,
            language_id = CASE WHEN v_payload ? 'language_id' THEN NULLIF(v_payload ->> 'language_id', '')::BIGINT ELSE language_id END,
            job_title = CASE WHEN v_payload ? 'job_title' THEN NULLIF(btrim(COALESCE(v_payload ->> 'job_title', '')), '') ELSE job_title END,
            company_name = CASE WHEN v_payload ? 'company_name' THEN NULLIF(btrim(COALESCE(v_payload ->> 'company_name', '')), '') ELSE company_name END,
            contact_company_id = CASE WHEN v_payload ? 'contact_company_id' THEN v_company_id ELSE contact_company_id END,
            date_of_birth = CASE WHEN v_payload ? 'date_of_birth' THEN user_parse_date(v_payload ->> 'date_of_birth') ELSE date_of_birth END,
            timezone = CASE WHEN v_payload ? 'timezone' THEN NULLIF(btrim(COALESCE(v_payload ->> 'timezone', '')), '') ELSE timezone END,
            avatar = CASE WHEN v_payload ? 'avatar' THEN NULLIF(v_payload ->> 'avatar', '') ELSE avatar END,
            employee_id = CASE WHEN v_payload ? 'employee_id' THEN v_employee_id ELSE employee_id END,
            permission_overrides = CASE WHEN v_payload ? 'permission_overrides' THEN (v_payload -> 'permission_overrides')::JSON ELSE permission_overrides END,
            mobile_permission_overrides = CASE WHEN v_payload ? 'mobile_permission_overrides' THEN (v_payload -> 'mobile_permission_overrides')::JSON ELSE mobile_permission_overrides END,
            microsoft_mailbox = CASE WHEN v_payload ? 'microsoft_mailbox' THEN NULLIF(v_payload ->> 'microsoft_mailbox', '') ELSE microsoft_mailbox END,
            microsoft_tenant_id = CASE WHEN v_payload ? 'microsoft_tenant_id' THEN NULLIF(v_payload ->> 'microsoft_tenant_id', '')::UUID ELSE microsoft_tenant_id END,
            microsoft_client_id = CASE WHEN v_payload ? 'microsoft_client_id' THEN NULLIF(v_payload ->> 'microsoft_client_id', '')::UUID ELSE microsoft_client_id END,
            microsoft_client_secret = CASE WHEN v_payload ? 'microsoft_client_secret' THEN NULLIF(v_payload ->> 'microsoft_client_secret', '') ELSE microsoft_client_secret END,
            microsoft_client_secret_id = CASE WHEN v_payload ? 'microsoft_client_secret_id' THEN NULLIF(v_payload ->> 'microsoft_client_secret_id', '')::UUID ELSE microsoft_client_secret_id END,
            account_status = CASE WHEN v_payload ? 'account_status' THEN COALESCE(NULLIF(v_payload ->> 'account_status', ''), account_status) ELSE account_status END,
            updated_at = v_now
        WHERE id = "pId";
    END IF;

    IF v_payload ? 'emails' THEN
        DELETE FROM user_emails WHERE user_id = "pId";

        FOR v_item IN
            SELECT value FROM jsonb_array_elements(COALESCE(v_payload -> 'emails', '[]'::JSONB))
        LOOP
            v_email_value := NULLIF(lower(btrim(COALESCE(v_item ->> 'email', ''))), '');

            IF v_email_value IS NULL THEN
                CONTINUE;
            END IF;

            INSERT INTO user_emails (user_id, email, is_primary, is_two_factor, created_at, updated_at)
            VALUES ("pId", v_email_value, user_json_bool(v_item -> 'is_primary'), user_json_bool(v_item -> 'is_two_factor'), v_now, v_now);
        END LOOP;
    END IF;

    IF v_payload ? 'phones' THEN
        DELETE FROM user_phones WHERE user_id = "pId";

        FOR v_item IN
            SELECT value FROM jsonb_array_elements(COALESCE(v_payload -> 'phones', '[]'::JSONB))
        LOOP
            v_phone_value := NULLIF(btrim(COALESCE(v_item ->> 'phone', '')), '');

            IF v_phone_value IS NULL THEN
                CONTINUE;
            END IF;

            INSERT INTO user_phones (user_id, country, phone, is_primary, created_at, updated_at)
            VALUES (
                "pId",
                COALESCE(NULLIF(upper(btrim(COALESCE(v_item ->> 'country', ''))), ''), 'US'),
                v_phone_value,
                user_json_bool(v_item -> 'is_primary'),
                v_now,
                v_now
            );
        END LOOP;
    END IF;

    IF to_regclass('public.employees') IS NOT NULL AND v_payload ? 'employee_id' THEN
        UPDATE employees
        SET user_id = NULL, updated_at = v_now
        WHERE user_id = "pId"
          AND (v_employee_id IS NULL OR id <> v_employee_id);

        IF v_employee_id IS NOT NULL THEN
            UPDATE employees
            SET user_id = "pId", updated_at = v_now
            WHERE id = v_employee_id;
        END IF;
    END IF;

    IF to_regclass('public.client_company_users') IS NOT NULL AND (v_payload ? 'client_company_id' OR v_payload ? 'clear_client_company') THEN
        IF v_client_company_id IS NULL OR user_json_bool(v_payload -> 'clear_client_company') THEN
            DELETE FROM client_company_users WHERE user_id = "pId";
        ELSE
            IF user_json_bool(v_payload -> 'client_company_master') THEN
                UPDATE client_company_users
                SET is_master = FALSE, updated_at = v_now
                WHERE client_company_id = v_client_company_id;
            END IF;

            INSERT INTO client_company_users (
                client_company_id,
                user_id,
                is_master,
                all_projects,
                invited_by,
                can_view_progress,
                can_view_photos,
                can_view_videos,
                created_at,
                updated_at
            ) VALUES (
                v_client_company_id,
                "pId",
                user_json_bool(v_payload -> 'client_company_master'),
                COALESCE(user_json_bool(v_payload -> 'client_all_projects'), TRUE),
                NULLIF(v_payload ->> 'invited_by', '')::BIGINT,
                COALESCE(user_json_bool(v_payload -> 'can_view_progress'), TRUE),
                COALESCE(user_json_bool(v_payload -> 'can_view_photos'), TRUE),
                COALESCE(user_json_bool(v_payload -> 'can_view_videos'), TRUE),
                v_now,
                v_now
            )
            ON CONFLICT (user_id) DO UPDATE
            SET
                is_master = EXCLUDED.is_master,
                all_projects = EXCLUDED.all_projects,
                can_view_progress = EXCLUDED.can_view_progress,
                can_view_photos = EXCLUDED.can_view_photos,
                can_view_videos = EXCLUDED.can_view_videos,
                updated_at = v_now;

            DELETE FROM client_company_users
            WHERE user_id = "pId" AND client_company_id <> v_client_company_id;
        END IF;
    END IF;

    IF to_regclass('public.user_company_memberships') IS NOT NULL THEN
        SELECT id INTO v_internal_company_id
        FROM companies
        WHERE is_active = TRUE
        ORDER BY id DESC
        LIMIT 1;

        DELETE FROM user_company_memberships WHERE user_id = "pId";

        IF v_client_company_id IS NOT NULL THEN
            INSERT INTO user_company_memberships (
                user_id, company_id, client_company_id, user_level_id, is_default, is_active, created_at, updated_at
            ) VALUES (
                "pId", NULL, v_client_company_id, v_level_id, TRUE, TRUE, v_now, v_now
            );
        ELSE
            INSERT INTO user_company_memberships (
                user_id, company_id, client_company_id, user_level_id, is_default, is_active, created_at, updated_at
            ) VALUES (
                "pId", v_internal_company_id, NULL, v_level_id, TRUE, TRUE, v_now, v_now
            );
        END IF;

        IF v_payload ? 'additional_level_ids' THEN
            FOR v_item IN
                SELECT value FROM jsonb_array_elements(COALESCE(v_payload -> 'additional_level_ids', '[]'::JSONB))
            LOOP
                v_level_item := NULLIF(v_item #>> '{}', '')::BIGINT;

                IF v_level_item IS NULL OR v_level_item = v_level_id THEN
                    CONTINUE;
                END IF;

                INSERT INTO user_company_memberships (
                    user_id, company_id, client_company_id, user_level_id, is_default, is_active, created_at, updated_at
                ) VALUES (
                    "pId", v_internal_company_id, NULL, v_level_item, FALSE, TRUE, v_now, v_now
                );
            END LOOP;
        END IF;
    END IF;

    PERFORM user_secure_store("pId");
END;
$$;

CREATE VIEW v_user_information AS
SELECT
    (info ->> 'id')::BIGINT AS id,
    (info ->> 'uuid')::UUID AS uuid,
    info ->> 'name' AS name,
    info ->> 'email' AS email,
    info ->> 'job_title' AS job_title,
    info ->> 'profile_title' AS profile_title,
    info ->> 'role' AS role,
    info ->> 'avatar' AS avatar,
    info ->> 'account_status' AS account_status,
    NULLIF(info ->> 'level_id', '')::BIGINT AS level_id,
    NULLIF(info ->> 'level_uuid', '')::UUID AS level_uuid,
    info ->> 'level_name' AS level_name,
    info ->> 'level_scope' AS level_scope,
    info -> 'level_permissions' AS level_permissions,
    info -> 'level_mobile_permissions' AS level_mobile_permissions,
    NULLIF(info ->> 'language_id', '')::BIGINT AS language_id,
    info ->> 'language_name' AS language_name,
    info ->> 'language_abbreviation' AS language_abbreviation,
    info -> 'permission_overrides' AS permission_overrides,
    info -> 'mobile_permission_overrides' AS mobile_permission_overrides,
    info ->> 'company_name' AS company_name,
    NULLIF(info ->> 'contact_company_id', '')::BIGINT AS contact_company_id,
    info ->> 'contact_company_name' AS contact_company_name,
    NULLIF(info ->> 'employee_id', '')::BIGINT AS employee_id,
    NULLIF(info ->> 'employee_uuid', '')::UUID AS employee_uuid,
    info ->> 'employee_name' AS employee_name,
    info ->> 'timezone' AS timezone,
    info ->> 'microsoft_mailbox' AS microsoft_mailbox,
    NULLIF(info ->> 'microsoft_tenant_id', '')::UUID AS microsoft_tenant_id,
    NULLIF(info ->> 'microsoft_client_id', '')::UUID AS microsoft_client_id,
    NULLIF(info ->> 'microsoft_client_secret_id', '')::UUID AS microsoft_client_secret_id,
    COALESCE((info ->> 'microsoft_secret_saved')::BOOLEAN, FALSE) AS microsoft_secret_saved,
    COALESCE((info ->> 'two_factor_enabled')::BOOLEAN, FALSE) AS two_factor_enabled,
    info ->> 'last_login_device' AS last_login_device,
    NULLIF(info ->> 'deleted_at', '')::TIMESTAMP AS deleted_at,
    NULLIF(info ->> 'date_of_birth', '')::DATE AS date_of_birth,
    info ->> 'date_of_birth_on' AS date_of_birth_on,
    info ->> 'created_on' AS created_on,
    info ->> 'updated_on' AS updated_on,
    info ->> 'last_login_on' AS last_login_on,
    info ->> 'last_seen_on' AS last_seen_on,
    info ->> 'email_verified_on' AS email_verified_on,
    NULLIF(info ->> 'client_company_id', '')::BIGINT AS client_company_id,
    NULLIF(info ->> 'client_company_uuid', '')::UUID AS client_company_uuid,
    info ->> 'client_company_name' AS client_company_name,
    COALESCE((info ->> 'client_company_is_master')::BOOLEAN, FALSE) AS client_company_is_master,
    COALESCE((info ->> 'client_all_projects')::BOOLEAN, FALSE) AS client_all_projects,
    info ->> 'primary_email' AS primary_email,
    info ->> 'primary_phone' AS primary_phone,
    info ->> 'primary_phone_country' AS primary_phone_country,
    COALESCE(info -> 'contact_emails', '[]'::JSONB) AS contact_emails,
    COALESCE(info -> 'contact_phones', '[]'::JSONB) AS contact_phones,
    COALESCE(info -> 'memberships', '[]'::JSONB) AS memberships,
    COALESCE(info -> 'additional_levels', '[]'::JSONB) AS additional_levels,
    COALESCE(info -> 'client_company_members', '[]'::JSONB) AS client_company_members
FROM (
    SELECT user_decrypt(payload)::JSONB AS info
    FROM user_secure_records
) decrypted;

COMMENT ON PROCEDURE sp_manage_user(INTEGER, BIGINT, JSONB) IS
    'pType 1 insert, 2 update, 3 delete or archive. Encrypts the saved user information with pgcrypto.';

COMMENT ON VIEW v_user_information IS
    'Decrypts user information. Set app.encryption_key before querying. Dates are MM/DD/YYYY. One-to-many fields are JSON.';
