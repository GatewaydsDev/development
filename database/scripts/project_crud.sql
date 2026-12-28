-- Projects listing view with JSON one-to-many fields, plus sp_manage_project
-- for insert (pType 1), update (pType 2), and archive (pType 3).

DROP PROCEDURE IF EXISTS sp_manage_project(INTEGER, JSONB, JSONB);
DROP VIEW IF EXISTS vw_projects_list;
DROP FUNCTION IF EXISTS project_payload_text(JSONB, TEXT);
DROP FUNCTION IF EXISTS project_payload_bigint(JSONB, TEXT);

CREATE OR REPLACE FUNCTION project_payload_text(p_payload JSONB, p_key TEXT)
RETURNS TEXT
LANGUAGE sql
IMMUTABLE
AS $$
    SELECT NULLIF(BTRIM(p_payload ->> p_key), '');
$$;

CREATE OR REPLACE FUNCTION project_payload_bigint(p_payload JSONB, p_key TEXT)
RETURNS BIGINT
LANGUAGE sql
IMMUTABLE
AS $$
    SELECT CASE
        WHEN project_payload_text(p_payload, p_key) IS NULL THEN NULL
        ELSE (p_payload ->> p_key)::bigint
    END;
$$;

CREATE VIEW vw_projects_list AS
SELECT
    p.id,
    p.uuid,
    p.project_number,
    p.name,
    p.assigned_to,
    p.project_manager_id,
    p.created_by,
    p.service_type,
    p.project_status_id,
    s.name AS status_name,
    s.slug AS status_slug,
    p.priority,
    p.site_address_line_1,
    p.site_city,
    p.site_state,
    p.award_status,
    p.is_nda,
    p.created_at,
    p.updated_at,
    p.deleted_at,
    au.name AS assignee_name,
    pm.name AS project_manager_name,
    (
        SELECT jsonb_build_object(
            'id', cc.id,
            'uuid', cc.uuid,
            'name', cc.name,
            'email', (
                SELECT e.email
                FROM contact_company_email_addresses e
                WHERE e.contact_company_id = cc.id
                ORDER BY e.id
                LIMIT 1
            ),
            'phone', (
                SELECT ph.phone_number
                FROM contact_company_phone_numbers ph
                WHERE ph.contact_company_id = cc.id
                ORDER BY ph.id
                LIMIT 1
            )
        )
        FROM project_contact_company pcc
        JOIN contact_companies cc ON cc.id = pcc.contact_company_id AND cc.deleted_at IS NULL
        WHERE pcc.project_id = p.id
        ORDER BY cc.name
        LIMIT 1
    ) AS client_info,
    COALESCE((
        SELECT jsonb_agg(jsonb_build_object(
            'id', cc.id,
            'uuid', cc.uuid,
            'name', cc.name
        ) ORDER BY cc.name)
        FROM project_contact_company pcc
        JOIN contact_companies cc ON cc.id = pcc.contact_company_id AND cc.deleted_at IS NULL
        WHERE pcc.project_id = p.id
    ), '[]'::jsonb) AS companies,
    COALESCE((
        SELECT jsonb_agg(jsonb_build_object(
            'id', c.id,
            'name', c.name,
            'role', COALESCE(NULLIF(c.role, ''), 'contractor'),
            'email', c.email,
            'phone_number', c.phone_number,
            'contact_name', c.contact_name
        ) ORDER BY c.name)
        FROM project_contractor pc
        JOIN contractors c ON c.id = pc.contractor_id
        WHERE pc.project_id = p.id
    ), '[]'::jsonb) AS contractors,
    COALESCE((
        SELECT jsonb_agg(member ORDER BY member ->> 'role', member ->> 'name')
        FROM (
            SELECT jsonb_build_object('id', pm.id, 'name', pm.name, 'role', 'manager') AS member
            WHERE pm.id IS NOT NULL
            UNION ALL
            SELECT jsonb_build_object('id', au.id, 'name', au.name, 'role', 'assignee')
            WHERE au.id IS NOT NULL
            UNION ALL
            SELECT jsonb_build_object('id', u.id, 'name', u.name, 'role', 'access')
            FROM project_access_users pau
            JOIN users u ON u.id = pau.user_id
            WHERE pau.project_id = p.id
        ) team
    ), '[]'::jsonb) AS assigned_team,
    COALESCE((
        SELECT jsonb_agg(jsonb_build_object(
            'event', a.event_type,
            'label', COALESCE(NULLIF(a.description, ''), a.action, 'Updated'),
            'occurred_on', to_char(a.occurred_at AT TIME ZONE 'UTC', 'MM/DD/YYYY HH12:MI AM')
        ) ORDER BY a.occurred_at DESC, a.id DESC)
        FROM (
            SELECT *
            FROM user_activities
            WHERE subject_id = p.id
              AND subject_type LIKE '%Project'
            ORDER BY occurred_at DESC, id DESC
            LIMIT 8
        ) a
    ), '[]'::jsonb) AS recent_activity,
    jsonb_build_object(
        'quotations', (SELECT COUNT(*) FROM quotations q WHERE q.project_id = p.id),
        'bids', (SELECT COUNT(*) FROM bids b WHERE b.project_id = p.id),
        'takeoffs', (SELECT COUNT(*) FROM takeoffs t WHERE t.project_id = p.id),
        'contracts', (SELECT COUNT(*) FROM project_contracts c WHERE c.project_id = p.id)
    ) AS counts_summary,
    (SELECT q.quotation_number FROM quotations q WHERE q.project_id = p.id ORDER BY q.id DESC LIMIT 1) AS latest_quotation_number,
    (SELECT q.title FROM quotations q WHERE q.project_id = p.id ORDER BY q.id DESC LIMIT 1) AS latest_quotation_title,
    (SELECT q.status FROM quotations q WHERE q.project_id = p.id ORDER BY q.id DESC LIMIT 1) AS latest_quotation_status,
    (SELECT q.uuid FROM quotations q WHERE q.project_id = p.id ORDER BY q.id DESC LIMIT 1) AS latest_quotation_uuid,
    (SELECT b.id FROM bids b WHERE b.project_id = p.id ORDER BY b.id DESC LIMIT 1) AS latest_bid_id,
    (SELECT b.uuid FROM bids b WHERE b.project_id = p.id ORDER BY b.id DESC LIMIT 1) AS latest_bid_uuid,
    (SELECT t.title FROM takeoffs t WHERE t.project_id = p.id ORDER BY t.id DESC LIMIT 1) AS latest_takeoff_title,
    (SELECT t.status FROM takeoffs t WHERE t.project_id = p.id ORDER BY t.id DESC LIMIT 1) AS latest_takeoff_status,
    (SELECT t.uuid FROM takeoffs t WHERE t.project_id = p.id ORDER BY t.id DESC LIMIT 1) AS latest_takeoff_uuid
FROM projects p
LEFT JOIN project_statuses s ON s.id = p.project_status_id
LEFT JOIN users au ON au.id = p.assigned_to
LEFT JOIN users pm ON pm.id = p.project_manager_id;

CREATE OR REPLACE PROCEDURE sp_manage_project(
    IN "pType" INTEGER,
    IN "pPayload" JSONB,
    OUT "pResult" JSONB
)
LANGUAGE plpgsql
AS $$
DECLARE
    v_id bigint;
    v_uuid uuid;
    v_number text;
    v_year integer;
    v_next integer;
    v_item jsonb;
BEGIN
    IF "pType" IS NULL OR "pType" NOT IN (1, 2, 3) THEN
        "pResult" := jsonb_build_object('success', false, 'id', NULL, 'message', 'pType must be 1 (insert), 2 (update), or 3 (delete).');
        RETURN;
    END IF;

    IF "pPayload" IS NULL THEN
        "pPayload" := '{}'::jsonb;
    END IF;

    IF "pType" = 3 THEN
        v_id := project_payload_bigint("pPayload", 'id');

        IF v_id IS NULL THEN
            "pResult" := jsonb_build_object('success', false, 'id', NULL, 'message', 'Project id is required to archive.');
            RETURN;
        END IF;

        UPDATE projects
        SET deleted_at = NOW(), updated_at = NOW()
        WHERE id = v_id
          AND deleted_at IS NULL;

        IF NOT FOUND THEN
            "pResult" := jsonb_build_object('success', false, 'id', v_id, 'message', 'Project was not found.');
            RETURN;
        END IF;

        "pResult" := jsonb_build_object('success', true, 'id', v_id, 'message', 'Project archived.');
        RETURN;
    END IF;

    IF project_payload_text("pPayload", 'name') IS NULL AND "pType" = 1 THEN
        "pResult" := jsonb_build_object('success', false, 'id', NULL, 'message', 'Project name is required.');
        RETURN;
    END IF;

    IF "pType" = 1 THEN
        v_uuid := COALESCE(NULLIF(project_payload_text("pPayload", 'uuid'), '')::uuid, gen_random_uuid());
        v_number := project_payload_text("pPayload", 'project_number');

        IF v_number IS NULL THEN
            v_year := EXTRACT(YEAR FROM NOW())::integer;
            SELECT COALESCE(MAX(NULLIF(regexp_replace(project_number, '^GDS-' || v_year || '-', ''), '')::integer), 0) + 1
            INTO v_next
            FROM projects
            WHERE project_number LIKE 'GDS-' || v_year || '-%';
            v_number := 'GDS-' || v_year || '-' || lpad(v_next::text, 4, '0');
        END IF;

        INSERT INTO projects (
            uuid, project_number, name, assigned_to, project_manager_id, created_by,
            service_type, project_status_id, priority,
            site_address_line_1, site_address_line_2, site_city, site_state, site_postal_code, site_country,
            estimated_start_date, estimated_end_date, completed_at, budget_amount,
            public_notes, internal_notes, is_nda, nda_signed_at, nda_expires_at, nda_notes,
            created_at, updated_at
        ) VALUES (
            v_uuid,
            v_number,
            project_payload_text("pPayload", 'name'),
            project_payload_bigint("pPayload", 'assigned_to'),
            project_payload_bigint("pPayload", 'project_manager_id'),
            project_payload_bigint("pPayload", 'created_by'),
            project_payload_text("pPayload", 'service_type'),
            COALESCE(project_payload_bigint("pPayload", 'project_status_id'), (SELECT id FROM project_statuses ORDER BY id LIMIT 1)),
            COALESCE(project_payload_text("pPayload", 'priority'), 'normal'),
            project_payload_text("pPayload", 'site_address_line_1'),
            project_payload_text("pPayload", 'site_address_line_2'),
            project_payload_text("pPayload", 'site_city'),
            project_payload_text("pPayload", 'site_state'),
            project_payload_text("pPayload", 'site_postal_code'),
            project_payload_text("pPayload", 'site_country'),
            NULLIF(project_payload_text("pPayload", 'estimated_start_date'), '')::date,
            NULLIF(project_payload_text("pPayload", 'estimated_end_date'), '')::date,
            NULLIF(project_payload_text("pPayload", 'completed_at'), '')::timestamp,
            NULLIF(project_payload_text("pPayload", 'budget_amount'), '')::numeric,
            project_payload_text("pPayload", 'public_notes'),
            project_payload_text("pPayload", 'internal_notes'),
            COALESCE(( "pPayload" ->> 'is_nda')::boolean, false),
            NULLIF(project_payload_text("pPayload", 'nda_signed_at'), '')::date,
            NULLIF(project_payload_text("pPayload", 'nda_expires_at'), '')::date,
            project_payload_text("pPayload", 'nda_notes'),
            NOW(),
            NOW()
        )
        RETURNING id INTO v_id;
    ELSE
        v_id := project_payload_bigint("pPayload", 'id');

        IF v_id IS NULL THEN
            "pResult" := jsonb_build_object('success', false, 'id', NULL, 'message', 'Project id is required to update.');
            RETURN;
        END IF;

        UPDATE projects SET
            name = COALESCE(project_payload_text("pPayload", 'name'), name),
            project_number = COALESCE(project_payload_text("pPayload", 'project_number'), project_number),
            assigned_to = CASE WHEN "pPayload" ? 'assigned_to' THEN project_payload_bigint("pPayload", 'assigned_to') ELSE assigned_to END,
            project_manager_id = CASE WHEN "pPayload" ? 'project_manager_id' THEN project_payload_bigint("pPayload", 'project_manager_id') ELSE project_manager_id END,
            service_type = CASE WHEN "pPayload" ? 'service_type' THEN project_payload_text("pPayload", 'service_type') ELSE service_type END,
            project_status_id = COALESCE(project_payload_bigint("pPayload", 'project_status_id'), project_status_id),
            priority = COALESCE(project_payload_text("pPayload", 'priority'), priority),
            site_address_line_1 = CASE WHEN "pPayload" ? 'site_address_line_1' THEN project_payload_text("pPayload", 'site_address_line_1') ELSE site_address_line_1 END,
            site_address_line_2 = CASE WHEN "pPayload" ? 'site_address_line_2' THEN project_payload_text("pPayload", 'site_address_line_2') ELSE site_address_line_2 END,
            site_city = CASE WHEN "pPayload" ? 'site_city' THEN project_payload_text("pPayload", 'site_city') ELSE site_city END,
            site_state = CASE WHEN "pPayload" ? 'site_state' THEN project_payload_text("pPayload", 'site_state') ELSE site_state END,
            site_postal_code = CASE WHEN "pPayload" ? 'site_postal_code' THEN project_payload_text("pPayload", 'site_postal_code') ELSE site_postal_code END,
            site_country = CASE WHEN "pPayload" ? 'site_country' THEN project_payload_text("pPayload", 'site_country') ELSE site_country END,
            estimated_start_date = CASE WHEN "pPayload" ? 'estimated_start_date' THEN NULLIF(project_payload_text("pPayload", 'estimated_start_date'), '')::date ELSE estimated_start_date END,
            estimated_end_date = CASE WHEN "pPayload" ? 'estimated_end_date' THEN NULLIF(project_payload_text("pPayload", 'estimated_end_date'), '')::date ELSE estimated_end_date END,
            completed_at = CASE WHEN "pPayload" ? 'completed_at' THEN NULLIF(project_payload_text("pPayload", 'completed_at'), '')::timestamp ELSE completed_at END,
            budget_amount = CASE WHEN "pPayload" ? 'budget_amount' THEN NULLIF(project_payload_text("pPayload", 'budget_amount'), '')::numeric ELSE budget_amount END,
            public_notes = CASE WHEN "pPayload" ? 'public_notes' THEN project_payload_text("pPayload", 'public_notes') ELSE public_notes END,
            internal_notes = CASE WHEN "pPayload" ? 'internal_notes' THEN project_payload_text("pPayload", 'internal_notes') ELSE internal_notes END,
            is_nda = CASE WHEN "pPayload" ? 'is_nda' THEN COALESCE(("pPayload" ->> 'is_nda')::boolean, false) ELSE is_nda END,
            nda_signed_at = CASE WHEN "pPayload" ? 'nda_signed_at' THEN NULLIF(project_payload_text("pPayload", 'nda_signed_at'), '')::date ELSE nda_signed_at END,
            nda_expires_at = CASE WHEN "pPayload" ? 'nda_expires_at' THEN NULLIF(project_payload_text("pPayload", 'nda_expires_at'), '')::date ELSE nda_expires_at END,
            nda_notes = CASE WHEN "pPayload" ? 'nda_notes' THEN project_payload_text("pPayload", 'nda_notes') ELSE nda_notes END,
            updated_at = NOW()
        WHERE id = v_id
          AND deleted_at IS NULL;

        IF NOT FOUND THEN
            "pResult" := jsonb_build_object('success', false, 'id', v_id, 'message', 'Project was not found.');
            RETURN;
        END IF;
    END IF;

    IF "pPayload" ? 'contractor_ids' THEN
        DELETE FROM project_contractor WHERE project_id = v_id;
        FOR v_item IN SELECT value FROM jsonb_array_elements(COALESCE("pPayload" -> 'contractor_ids', '[]'::jsonb))
        LOOP
            INSERT INTO project_contractor (project_id, contractor_id, created_at, updated_at)
            VALUES (v_id, (v_item #>> '{}')::bigint, NOW(), NOW())
            ON CONFLICT DO NOTHING;
        END LOOP;
    END IF;

    IF "pPayload" ? 'company_ids' THEN
        DELETE FROM project_contact_company WHERE project_id = v_id;
        FOR v_item IN SELECT value FROM jsonb_array_elements(COALESCE("pPayload" -> 'company_ids', '[]'::jsonb))
        LOOP
            INSERT INTO project_contact_company (project_id, contact_company_id, created_at, updated_at)
            VALUES (v_id, (v_item #>> '{}')::bigint, NOW(), NOW())
            ON CONFLICT DO NOTHING;
        END LOOP;
    END IF;

    IF "pPayload" ? 'access_user_ids' THEN
        DELETE FROM project_access_users WHERE project_id = v_id;
        FOR v_item IN SELECT value FROM jsonb_array_elements(COALESCE("pPayload" -> 'access_user_ids', '[]'::jsonb))
        LOOP
            INSERT INTO project_access_users (project_id, user_id, created_at, updated_at)
            VALUES (v_id, (v_item #>> '{}')::bigint, NOW(), NOW())
            ON CONFLICT DO NOTHING;
        END LOOP;
    END IF;

    "pResult" := jsonb_build_object(
        'success', true,
        'id', v_id,
        'message', CASE WHEN "pType" = 1 THEN 'Project created.' ELSE 'Project updated.' END
    );
EXCEPTION
    WHEN OTHERS THEN
        "pResult" := jsonb_build_object('success', false, 'id', v_id, 'message', SQLERRM);
END;
$$;

COMMENT ON VIEW vw_projects_list IS 'Project directory rows with client, team, activity, and related counts.';
COMMENT ON PROCEDURE sp_manage_project(INTEGER, JSONB, JSONB) IS 'pType 1 insert, 2 update, 3 archive. Returns {success, id, message}.';
