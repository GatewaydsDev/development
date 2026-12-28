-- Encrypted items catalog for PostgreSQL 14+.
-- Requires the pgcrypto extension.
--
-- Encryption key
-- --------------
-- The view reads the session setting app.encryption_key.
-- Set it for the current session before querying:
--
--   SET app.encryption_key = 'your-secret-key';
--
-- Or keep the key inside the current transaction only:
--
--   SELECT set_config('app.encryption_key', 'your-secret-key', true);
--
-- sp_manage_item accepts the key as p_encryption_key. If that argument is
-- NULL or blank, the procedure uses current_setting('app.encryption_key').
-- Do not store the key in a table, and do not commit it to source control.
-- Prefer a session or transaction setting supplied by the application from
-- a secret manager or environment variable.

CREATE EXTENSION IF NOT EXISTS pgcrypto;

-- Lookup table. Category names stay readable so inserts and updates can JOIN.
CREATE TABLE IF NOT EXISTS item_categories (
    id BIGSERIAL PRIMARY KEY,
    name TEXT NOT NULL,
    CONSTRAINT item_categories_name_unique UNIQUE (name)
);

-- Parent table. Sensitive text, JSON, and every date are stored as BYTEA
-- after pgp_sym_encrypt(value::TEXT, key).
CREATE TABLE IF NOT EXISTS items (
    id BIGSERIAL PRIMARY KEY,
    category_id BIGINT NOT NULL REFERENCES item_categories (id),
    name BYTEA NOT NULL,
    owner_email BYTEA,
    details BYTEA,
    item_date BYTEA,
    created_at BYTEA NOT NULL,
    updated_at BYTEA NOT NULL,
    is_deleted BOOLEAN NOT NULL DEFAULT FALSE,
    deleted_at BYTEA
);

CREATE INDEX IF NOT EXISTS items_category_id_index ON items (category_id);
CREATE INDEX IF NOT EXISTS items_is_deleted_index ON items (is_deleted);

-- One-to-many children of items.
CREATE TABLE IF NOT EXISTS item_notes (
    id BIGSERIAL PRIMARY KEY,
    item_id BIGINT NOT NULL REFERENCES items (id),
    note_body BYTEA NOT NULL,
    noted_at BYTEA,
    created_at BYTEA NOT NULL,
    updated_at BYTEA NOT NULL,
    is_deleted BOOLEAN NOT NULL DEFAULT FALSE,
    deleted_at BYTEA
);

CREATE INDEX IF NOT EXISTS item_notes_item_id_index ON item_notes (item_id);
CREATE INDEX IF NOT EXISTS item_notes_is_deleted_index ON item_notes (is_deleted);

INSERT INTO item_categories (name)
VALUES ('Hardware'), ('Doors'), ('Accessories')
ON CONFLICT (name) DO NOTHING;

-- Resolve the encryption key from the procedure argument or the session GUC.
CREATE OR REPLACE FUNCTION item_encryption_key(p_encryption_key TEXT)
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
        RAISE EXCEPTION 'Encryption key is required. Pass p_encryption_key or SET app.encryption_key.';
    END IF;

    RETURN v_key;
END;
$$;

-- Encrypt a text value. NULL stays NULL.
CREATE OR REPLACE FUNCTION item_encrypt(p_value TEXT, p_encryption_key TEXT)
RETURNS BYTEA
LANGUAGE sql
VOLATILE
AS $$
    SELECT CASE
        WHEN p_value IS NULL THEN NULL
        ELSE pgp_sym_encrypt(p_value, p_encryption_key)
    END;
$$;

-- Normalize a date or timestamp to UTC ISO-8601 text before encryption.
CREATE OR REPLACE FUNCTION item_normalize_timestamp(p_value TEXT)
RETURNS TEXT
LANGUAGE plpgsql
IMMUTABLE
AS $$
DECLARE
    v_value TEXT := NULLIF(btrim(COALESCE(p_value, '')), '');
BEGIN
    IF v_value IS NULL THEN
        RETURN NULL;
    END IF;

    IF v_value ~ '^\d{1,2}/\d{1,2}/\d{4}$' THEN
        RETURN to_char(to_timestamp(v_value, 'MM/DD/YYYY') AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS"Z"');
    END IF;

    RETURN to_char(v_value::timestamptz AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS"Z"');
END;
$$;

CREATE OR REPLACE FUNCTION item_now_text()
RETURNS TEXT
LANGUAGE sql
STABLE
AS $$
    SELECT to_char(clock_timestamp() AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS"Z"');
$$;

-- pType: 1 = Insert, 2 = Update, 3 = Mark as deleted.
-- p_id is NULL on insert and is filled with the new items.id.
CREATE OR REPLACE PROCEDURE sp_manage_item(
    pType SMALLINT,
    p_data JSONB DEFAULT '{}'::jsonb,
    INOUT p_id BIGINT DEFAULT NULL,
    p_encryption_key TEXT DEFAULT NULL
)
LANGUAGE plpgsql
AS $$
DECLARE
    v_key TEXT;
    v_now TEXT;
    v_category_id BIGINT;
    v_category_name TEXT;
    v_name TEXT;
    v_owner_email TEXT;
    v_details JSONB;
    v_item_date TEXT;
    v_existing_id BIGINT;
    v_note JSONB;
    v_note_id BIGINT;
    v_kept_note_ids BIGINT[] := ARRAY[]::BIGINT[];
BEGIN
    v_key := item_encryption_key(p_encryption_key);
    v_now := item_now_text();
    p_data := COALESCE(p_data, '{}'::jsonb);

    CASE pType
        WHEN 1 THEN
            v_name := NULLIF(btrim(COALESCE(p_data ->> 'name', '')), '');
            v_owner_email := NULLIF(btrim(COALESCE(p_data ->> 'owner_email', '')), '');
            v_details := CASE
                WHEN p_data ? 'details' AND jsonb_typeof(p_data -> 'details') IN ('object', 'array')
                    THEN p_data -> 'details'
                ELSE '{}'::jsonb
            END;
            v_item_date := item_normalize_timestamp(p_data ->> 'item_date');
            v_category_id := NULLIF(p_data ->> 'category_id', '')::BIGINT;
            v_category_name := NULLIF(btrim(COALESCE(p_data ->> 'category_name', '')), '');

            IF v_name IS NULL THEN
                RAISE EXCEPTION 'Insert requires p_data.name.';
            END IF;

            -- Resolve the lookup row by id or name.
            SELECT c.id
            INTO v_category_id
            FROM item_categories c
            WHERE (v_category_id IS NOT NULL AND c.id = v_category_id)
               OR (v_category_id IS NULL AND v_category_name IS NOT NULL AND c.name = v_category_name)
            LIMIT 1;

            IF v_category_id IS NULL THEN
                RAISE EXCEPTION 'Unknown item category. Pass category_id or category_name.';
            END IF;

            INSERT INTO items (
                category_id,
                name,
                owner_email,
                details,
                item_date,
                created_at,
                updated_at,
                is_deleted,
                deleted_at
            )
            VALUES (
                v_category_id,
                item_encrypt(v_name, v_key),
                item_encrypt(v_owner_email, v_key),
                item_encrypt(v_details::TEXT, v_key),
                item_encrypt(v_item_date, v_key),
                item_encrypt(v_now, v_key),
                item_encrypt(v_now, v_key),
                FALSE,
                NULL
            )
            RETURNING id INTO p_id;

            FOR v_note IN
                SELECT value
                FROM jsonb_array_elements(
                    CASE
                        WHEN jsonb_typeof(p_data -> 'notes') = 'array' THEN p_data -> 'notes'
                        ELSE '[]'::jsonb
                    END
                )
            LOOP
                IF NULLIF(btrim(COALESCE(v_note ->> 'note_body', '')), '') IS NULL THEN
                    CONTINUE;
                END IF;

                INSERT INTO item_notes (
                    item_id,
                    note_body,
                    noted_at,
                    created_at,
                    updated_at,
                    is_deleted,
                    deleted_at
                )
                VALUES (
                    p_id,
                    item_encrypt(v_note ->> 'note_body', v_key),
                    item_encrypt(item_normalize_timestamp(v_note ->> 'noted_at'), v_key),
                    item_encrypt(v_now, v_key),
                    item_encrypt(v_now, v_key),
                    FALSE,
                    NULL
                );
            END LOOP;

        WHEN 2 THEN
            IF p_id IS NULL THEN
                RAISE EXCEPTION 'Update requires p_id.';
            END IF;

            SELECT i.id, i.category_id
            INTO v_existing_id, v_category_id
            FROM items i
            JOIN item_categories c ON c.id = i.category_id
            WHERE i.id = p_id
              AND i.is_deleted = FALSE;

            IF v_existing_id IS NULL THEN
                RAISE EXCEPTION 'Item % was not found or is already deleted.', p_id;
            END IF;

            IF p_data ? 'category_id' OR p_data ? 'category_name' THEN
                v_category_id := NULLIF(p_data ->> 'category_id', '')::BIGINT;
                v_category_name := NULLIF(btrim(COALESCE(p_data ->> 'category_name', '')), '');

                SELECT c.id
                INTO v_category_id
                FROM item_categories c
                WHERE (v_category_id IS NOT NULL AND c.id = v_category_id)
                   OR (v_category_id IS NULL AND v_category_name IS NOT NULL AND c.name = v_category_name)
                LIMIT 1;

                IF v_category_id IS NULL THEN
                    RAISE EXCEPTION 'Unknown item category. Pass category_id or category_name.';
                END IF;
            END IF;

            UPDATE items i
            SET
                category_id = v_category_id,
                name = CASE
                    WHEN p_data ? 'name' THEN item_encrypt(NULLIF(btrim(p_data ->> 'name'), ''), v_key)
                    ELSE i.name
                END,
                owner_email = CASE
                    WHEN p_data ? 'owner_email' THEN item_encrypt(NULLIF(btrim(p_data ->> 'owner_email'), ''), v_key)
                    ELSE i.owner_email
                END,
                details = CASE
                    WHEN p_data ? 'details' AND jsonb_typeof(p_data -> 'details') IN ('object', 'array')
                        THEN item_encrypt((p_data -> 'details')::TEXT, v_key)
                    ELSE i.details
                END,
                item_date = CASE
                    WHEN p_data ? 'item_date' THEN item_encrypt(item_normalize_timestamp(p_data ->> 'item_date'), v_key)
                    ELSE i.item_date
                END,
                updated_at = item_encrypt(v_now, v_key)
            FROM item_categories c
            WHERE i.id = p_id
              AND i.is_deleted = FALSE
              AND c.id = v_category_id;

            IF p_data ? 'notes' THEN
                FOR v_note IN
                    SELECT value
                    FROM jsonb_array_elements(
                        CASE
                            WHEN jsonb_typeof(p_data -> 'notes') = 'array' THEN p_data -> 'notes'
                            ELSE '[]'::jsonb
                        END
                    )
                LOOP
                    v_note_id := NULLIF(v_note ->> 'id', '')::BIGINT;

                    IF v_note_id IS NOT NULL THEN
                        UPDATE item_notes n
                        SET
                            note_body = CASE
                                WHEN v_note ? 'note_body' THEN item_encrypt(NULLIF(btrim(v_note ->> 'note_body'), ''), v_key)
                                ELSE n.note_body
                            END,
                            noted_at = CASE
                                WHEN v_note ? 'noted_at' THEN item_encrypt(item_normalize_timestamp(v_note ->> 'noted_at'), v_key)
                                ELSE n.noted_at
                            END,
                            updated_at = item_encrypt(v_now, v_key)
                        FROM items i
                        WHERE n.id = v_note_id
                          AND n.item_id = i.id
                          AND i.id = p_id
                          AND n.is_deleted = FALSE
                          AND i.is_deleted = FALSE;

                        v_kept_note_ids := array_append(v_kept_note_ids, v_note_id);
                    ELSIF NULLIF(btrim(COALESCE(v_note ->> 'note_body', '')), '') IS NOT NULL THEN
                        INSERT INTO item_notes (
                            item_id,
                            note_body,
                            noted_at,
                            created_at,
                            updated_at,
                            is_deleted,
                            deleted_at
                        )
                        VALUES (
                            p_id,
                            item_encrypt(v_note ->> 'note_body', v_key),
                            item_encrypt(item_normalize_timestamp(v_note ->> 'noted_at'), v_key),
                            item_encrypt(v_now, v_key),
                            item_encrypt(v_now, v_key),
                            FALSE,
                            NULL
                        )
                        RETURNING id INTO v_note_id;

                        v_kept_note_ids := array_append(v_kept_note_ids, v_note_id);
                    END IF;
                END LOOP;

                UPDATE item_notes n
                SET
                    is_deleted = TRUE,
                    deleted_at = item_encrypt(v_now, v_key),
                    updated_at = item_encrypt(v_now, v_key)
                FROM items i
                WHERE n.item_id = i.id
                  AND i.id = p_id
                  AND n.is_deleted = FALSE
                  AND NOT (n.id = ANY (v_kept_note_ids));
            END IF;

        WHEN 3 THEN
            IF p_id IS NULL THEN
                RAISE EXCEPTION 'Delete requires p_id.';
            END IF;

            SELECT i.id
            INTO v_existing_id
            FROM items i
            JOIN item_categories c ON c.id = i.category_id
            WHERE i.id = p_id
              AND i.is_deleted = FALSE;

            IF v_existing_id IS NULL THEN
                RAISE EXCEPTION 'Item % was not found or is already deleted.', p_id;
            END IF;

            UPDATE items
            SET
                is_deleted = TRUE,
                deleted_at = item_encrypt(v_now, v_key),
                updated_at = item_encrypt(v_now, v_key)
            WHERE id = p_id
              AND is_deleted = FALSE;

            UPDATE item_notes n
            SET
                is_deleted = TRUE,
                deleted_at = item_encrypt(v_now, v_key),
                updated_at = item_encrypt(v_now, v_key)
            FROM items i
            WHERE n.item_id = i.id
              AND i.id = p_id
              AND n.is_deleted = FALSE;

        ELSE
            RAISE EXCEPTION 'Invalid pType: %. Expected 1 (Insert), 2 (Update), or 3 (Delete).', pType;
    END CASE;
END;
$$;

COMMENT ON PROCEDURE sp_manage_item(SMALLINT, JSONB, BIGINT, TEXT) IS
    'pType 1 insert, 2 update, 3 soft delete. Encrypts sensitive fields, JSON, and dates with pgcrypto.';

-- Decrypt live items for application reads.
-- Run this in the same session before querying:
--   SET app.encryption_key = 'your-secret-key';
DROP VIEW IF EXISTS v_items_decrypted;

CREATE VIEW v_items_decrypted AS
SELECT
    i.id,
    i.category_id,
    c.name AS category_name,
    pgp_sym_decrypt(i.name, current_setting('app.encryption_key')) AS name,
    pgp_sym_decrypt(i.owner_email, current_setting('app.encryption_key')) AS owner_email,
    CASE
        WHEN i.details IS NULL THEN NULL
        ELSE pgp_sym_decrypt(i.details, current_setting('app.encryption_key'))::JSONB
    END AS details,
    CASE
        WHEN i.item_date IS NULL THEN NULL
        ELSE TO_CHAR(
            pgp_sym_decrypt(i.item_date, current_setting('app.encryption_key'))::TIMESTAMPTZ,
            'MM/DD/YYYY'
        )
    END AS item_date,
    TO_CHAR(
        pgp_sym_decrypt(i.created_at, current_setting('app.encryption_key'))::TIMESTAMPTZ,
        'MM/DD/YYYY'
    ) AS created_at,
    TO_CHAR(
        pgp_sym_decrypt(i.updated_at, current_setting('app.encryption_key'))::TIMESTAMPTZ,
        'MM/DD/YYYY'
    ) AS updated_at,
    i.is_deleted,
    COALESCE(
        jsonb_agg(
            jsonb_build_object(
                'id', n.id,
                'note_body', pgp_sym_decrypt(n.note_body, current_setting('app.encryption_key')),
                'noted_at', CASE
                    WHEN n.noted_at IS NULL THEN NULL
                    ELSE TO_CHAR(
                        pgp_sym_decrypt(n.noted_at, current_setting('app.encryption_key'))::TIMESTAMPTZ,
                        'MM/DD/YYYY'
                    )
                END,
                'created_at', TO_CHAR(
                    pgp_sym_decrypt(n.created_at, current_setting('app.encryption_key'))::TIMESTAMPTZ,
                    'MM/DD/YYYY'
                ),
                'updated_at', TO_CHAR(
                    pgp_sym_decrypt(n.updated_at, current_setting('app.encryption_key'))::TIMESTAMPTZ,
                    'MM/DD/YYYY'
                )
            )
            ORDER BY n.id
        ) FILTER (WHERE n.id IS NOT NULL),
        '[]'::JSONB
    ) AS notes
FROM items i
JOIN item_categories c ON c.id = i.category_id
LEFT JOIN item_notes n
    ON n.item_id = i.id
   AND n.is_deleted = FALSE
WHERE i.is_deleted = FALSE
GROUP BY
    i.id,
    i.category_id,
    c.name,
    i.name,
    i.owner_email,
    i.details,
    i.item_date,
    i.created_at,
    i.updated_at,
    i.is_deleted;

COMMENT ON VIEW v_items_decrypted IS
    'Set the session key before querying: SET app.encryption_key = ''your-secret-key''; Dates are MM/DD/YYYY. notes is a JSONB array.';

-- Usage examples. Uncomment after SET app.encryption_key or by passing the key.
--
-- SET app.encryption_key = 'your-secret-key';
--
-- Insert (pType = 1). p_id starts NULL and returns the new id.
-- CALL sp_manage_item(
--     1::SMALLINT,
--     '{
--         "name": "Lobby closer",
--         "owner_email": "owner@example.com",
--         "category_name": "Hardware",
--         "item_date": "12/21/2026",
--         "details": {"finish": "satin chrome", "fire_rated": true},
--         "notes": [
--             {"note_body": "Measure the header before install.", "noted_at": "12/20/2026"},
--             {"note_body": "Confirm the closer arm length.", "noted_at": "12/21/2026"}
--         ]
--     }'::JSONB,
--     NULL,
--     'your-secret-key'
-- );
--
-- Update (pType = 2). Include note ids to keep or change those children.
-- CALL sp_manage_item(
--     2::SMALLINT,
--     '{
--         "name": "Lobby closer, revised",
--         "category_id": 1,
--         "item_date": "12/22/2026",
--         "details": {"finish": "dark bronze", "fire_rated": true},
--         "notes": [
--             {"id": 1, "note_body": "Header measurement confirmed.", "noted_at": "12/22/2026"},
--             {"note_body": "Ship with a spare arm.", "noted_at": "12/22/2026"}
--         ]
--     }'::JSONB,
--     1,
--     'your-secret-key'
-- );
--
-- Soft delete (pType = 3). Sets is_deleted and encrypts deleted_at. No physical DELETE.
-- CALL sp_manage_item(
--     3::SMALLINT,
--     '{}'::JSONB,
--     1,
--     'your-secret-key'
-- );
--
-- Read decrypted rows. The session key must already be set.
-- SELECT id, category_name, name, owner_email, details, item_date, created_at, updated_at, notes
-- FROM v_items_decrypted
-- ORDER BY id;
