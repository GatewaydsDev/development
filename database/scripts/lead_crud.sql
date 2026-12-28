-- Lead listing and form views, plus sp_manage_lead.
-- pType: 1 = insert, 2 = update, 3 = delete.
-- One-to-many details, reminders, and request items travel as JSON.

DROP PROCEDURE IF EXISTS sp_manage_lead(INTEGER, BIGINT, JSONB);
DROP VIEW IF EXISTS lead_form;
DROP VIEW IF EXISTS lead_listing;
DROP VIEW IF EXISTS lead_records;
DROP VIEW IF EXISTS lead_contractor_choices;
DROP VIEW IF EXISTS lead_project_choices;
DROP VIEW IF EXISTS lead_sender_records;

CREATE VIEW lead_sender_records AS
SELECT
    id,
    uuid::text AS uuid,
    name,
    created_at,
    updated_at
FROM lead_senders;

CREATE VIEW lead_project_choices AS
SELECT
    id,
    uuid::text AS uuid,
    project_number,
    name
FROM projects;

CREATE VIEW lead_contractor_choices AS
SELECT
    c.id,
    c.name,
    c.role,
    cc.name AS contact_name,
    cc.email,
    cc.phone_number
FROM contractors c
LEFT JOIN contractor_contacts cc ON cc.id = (
    SELECT contractor_contacts.id
    FROM contractor_contacts
    WHERE contractor_contacts.contractor_id = c.id
    ORDER BY contractor_contacts.is_primary DESC, contractor_contacts.id
    LIMIT 1
);

CREATE VIEW lead_records AS
SELECT
    id,
    uuid::text AS uuid,
    user_id,
    lead_sender_id,
    project_id,
    contractor_id,
    contractor_contact_id,
    introduction_template_id,
    follow_up_template_id,
    source,
    job_name,
    city,
    information,
    arrival_phone,
    email_from,
    email_sent_at,
    email_to,
    email_cc,
    email_subject,
    arrival_website,
    referred_by,
    arrival_detail,
    message,
    notes,
    status,
    received_on,
    created_at,
    updated_at,
    introduction_sent_at,
    follow_up_sent_at,
    introduction_sent_by_id,
    follow_up_sent_by_id
FROM leads;

CREATE VIEW lead_listing AS
SELECT
    l.id,
    l.uuid::text AS uuid,
    l.status,
    l.received_on,
    to_char(l.received_on, 'MM/DD/YYYY') AS received_on_display,
    s.name AS sender_name,
    c.name AS company_name,
    cc.name AS contact_name,
    cc.phone_number AS phone,
    l.job_name,
    l.city,
    l.information,
    l.arrival_detail,
    cc.email AS email,
    l.arrival_phone,
    l.email_from,
    l.email_to,
    l.email_cc,
    l.email_subject,
    l.arrival_website,
    l.referred_by,
    p.uuid::text AS project_uuid,
    p.project_number,
    p.name AS project_name,
    u.name AS recorded_by,
    l.introduction_sent_at,
    l.follow_up_sent_at,
    iu.name AS introduction_sent_by,
    fu.name AS follow_up_sent_by,
    introduction_templates.name AS introduction_template_name,
    follow_templates.name AS follow_up_template_name,
    COALESCE((
        SELECT json_agg(btrim(regexp_replace(i.term, '\s+', ' ', 'g')) ORDER BY i.position, i.id)
        FROM lead_request_items i
        WHERE i.lead_id = l.id
          AND i.status = 'approved'
          AND btrim(i.term) <> ''
    ), '[]'::json) AS approved
FROM leads l
LEFT JOIN lead_senders s ON s.id = l.lead_sender_id
LEFT JOIN contractors c ON c.id = l.contractor_id
LEFT JOIN contractor_contacts cc ON cc.id = l.contractor_contact_id
LEFT JOIN projects p ON p.id = l.project_id
LEFT JOIN users u ON u.id = l.user_id
LEFT JOIN users iu ON iu.id = l.introduction_sent_by_id
LEFT JOIN users fu ON fu.id = l.follow_up_sent_by_id
LEFT JOIN contact_directory_email_templates introduction_templates ON introduction_templates.id = l.introduction_template_id
LEFT JOIN contact_directory_email_templates follow_templates ON follow_templates.id = l.follow_up_template_id;

CREATE VIEW lead_form AS
SELECT
    l.id,
    l.uuid::text AS uuid,
    l.user_id,
    l.lead_sender_id,
    s.name AS sender_name,
    l.project_id,
    l.contractor_id,
    c.name AS company_name,
    c.role AS party_role,
    l.contractor_contact_id,
    cc.name AS contact_name,
    cc.email AS email,
    cc.phone_number AS phone,
    l.introduction_template_id,
    l.follow_up_template_id,
    l.introduction_sent_at,
    l.follow_up_sent_at,
    l.introduction_sent_by_id,
    l.follow_up_sent_by_id,
    iu.name AS introduction_sent_by,
    fu.name AS follow_up_sent_by,
    l.source,
    l.job_name,
    l.city,
    l.information,
    l.arrival_phone,
    l.email_from,
    l.email_sent_at,
    l.email_to,
    l.email_cc,
    l.email_subject,
    l.arrival_website,
    l.referred_by,
    l.arrival_detail,
    l.message,
    l.notes,
    l.status,
    l.received_on,
    to_char(l.received_on, 'MM/DD/YYYY') AS received_on_display,
    l.created_at,
    l.updated_at,
    u.name AS recorded_by,
    p.uuid::text AS project_uuid,
    p.project_number,
    p.name AS project_name,
    p.site_address_line_1,
    p.site_address_line_2,
    p.site_city,
    p.site_state,
    p.site_postal_code,
    COALESCE((
        SELECT json_agg(json_build_object(
            'id', d.id,
            'uuid', d.uuid,
            'label', d.label,
            'value', d.value,
            'position', d.position
        ) ORDER BY d.position, d.id)
        FROM lead_details d
        WHERE d.lead_id = l.id
    ), '[]'::json) AS details,
    COALESCE((
        SELECT json_agg(json_build_object(
            'id', r.id,
            'uuid', r.uuid,
            'kind', r.kind,
            'date', to_char(r.remind_at, 'YYYY-MM-DD'),
            'type', r.follow_up_type,
            'subject', r.subject,
            'outcome', r.outcome,
            'note', r.note,
            'next_on', to_char(r.next_on, 'YYYY-MM-DD'),
            'remind_at', to_char(r.remind_at, 'YYYY-MM-DD"T"HH24:MI'),
            'user_id', r.user_id
        ) ORDER BY r.remind_at, r.id)
        FROM lead_reminders r
        WHERE r.lead_id = l.id
    ), '[]'::json) AS reminders,
    COALESCE((
        SELECT json_agg(json_build_object(
            'id', i.id,
            'term', i.term,
            'group_label', i.group_label,
            'excerpt', i.excerpt,
            'status', i.status,
            'position', i.position
        ) ORDER BY i.position, i.id)
        FROM lead_request_items i
        WHERE i.lead_id = l.id
    ), '[]'::json) AS request_items
FROM leads l
LEFT JOIN lead_senders s ON s.id = l.lead_sender_id
LEFT JOIN users u ON u.id = l.user_id
LEFT JOIN users iu ON iu.id = l.introduction_sent_by_id
LEFT JOIN users fu ON fu.id = l.follow_up_sent_by_id
LEFT JOIN projects p ON p.id = l.project_id
LEFT JOIN contractors c ON c.id = l.contractor_id
LEFT JOIN contractor_contacts cc ON cc.id = l.contractor_contact_id;

CREATE OR REPLACE FUNCTION lead_payload_text(p_payload jsonb, p_key text)
RETURNS text
LANGUAGE sql
IMMUTABLE
AS $$
    SELECT CASE
        WHEN p_payload IS NULL OR NOT (p_payload ? p_key) OR jsonb_typeof(p_payload -> p_key) = 'null' THEN NULL
        WHEN btrim(COALESCE(p_payload ->> p_key, '')) = '' THEN NULL
        ELSE p_payload ->> p_key
    END;
$$;

CREATE OR REPLACE FUNCTION lead_payload_bigint(p_payload jsonb, p_key text)
RETURNS bigint
LANGUAGE sql
IMMUTABLE
AS $$
    SELECT CASE
        WHEN lead_payload_text(p_payload, p_key) IS NULL THEN NULL
        ELSE (p_payload ->> p_key)::bigint
    END;
$$;

CREATE OR REPLACE PROCEDURE sp_manage_lead(IN "pType" INTEGER, INOUT "pId" BIGINT, IN "pPayload" JSONB)
LANGUAGE plpgsql
AS $$
DECLARE
    v_uuid uuid;
    v_item jsonb;
    v_position integer;
BEGIN
    IF "pType" IS NULL OR "pType" NOT IN (1, 2, 3) THEN
        RAISE EXCEPTION 'pType must be 1 (insert), 2 (update), or 3 (delete).';
    END IF;

    IF "pPayload" IS NULL THEN
        "pPayload" := '{}'::jsonb;
    END IF;

    IF "pType" = 3 THEN
        IF "pId" IS NULL THEN
            RAISE EXCEPTION 'pId is required when pType is 3 (delete).';
        END IF;

        DELETE FROM leads WHERE id = "pId";
        "pId" := NULL;
        RETURN;
    END IF;

    IF "pType" = 1 THEN
        v_uuid := COALESCE(NULLIF(lead_payload_text("pPayload", 'uuid'), '')::uuid, gen_random_uuid());

        INSERT INTO leads (
            uuid, user_id, lead_sender_id, project_id, contractor_id, contractor_contact_id,
            introduction_template_id, follow_up_template_id, source, job_name, city, information,
            arrival_phone, email_from, email_sent_at, email_to, email_cc, email_subject,
            arrival_website, referred_by, arrival_detail, message, notes, status, received_on,
            introduction_sent_at, follow_up_sent_at, introduction_sent_by_id, follow_up_sent_by_id,
            created_at, updated_at
        ) VALUES (
            v_uuid,
            lead_payload_bigint("pPayload", 'user_id'),
            lead_payload_bigint("pPayload", 'lead_sender_id'),
            lead_payload_bigint("pPayload", 'project_id'),
            lead_payload_bigint("pPayload", 'contractor_id'),
            lead_payload_bigint("pPayload", 'contractor_contact_id'),
            lead_payload_bigint("pPayload", 'introduction_template_id'),
            lead_payload_bigint("pPayload", 'follow_up_template_id'),
            COALESCE(lead_payload_text("pPayload", 'source'), 'other'),
            lead_payload_text("pPayload", 'job_name'),
            lead_payload_text("pPayload", 'city'),
            lead_payload_text("pPayload", 'information'),
            lead_payload_text("pPayload", 'arrival_phone'),
            lead_payload_text("pPayload", 'email_from'),
            NULLIF(lead_payload_text("pPayload", 'email_sent_at'), '')::timestamp,
            lead_payload_text("pPayload", 'email_to'),
            lead_payload_text("pPayload", 'email_cc'),
            lead_payload_text("pPayload", 'email_subject'),
            lead_payload_text("pPayload", 'arrival_website'),
            lead_payload_text("pPayload", 'referred_by'),
            lead_payload_text("pPayload", 'arrival_detail'),
            lead_payload_text("pPayload", 'message'),
            lead_payload_text("pPayload", 'notes'),
            COALESCE(lead_payload_text("pPayload", 'status'), 'new'),
            COALESCE(NULLIF(lead_payload_text("pPayload", 'received_on'), '')::date, CURRENT_DATE),
            NULLIF(lead_payload_text("pPayload", 'introduction_sent_at'), '')::timestamp,
            NULLIF(lead_payload_text("pPayload", 'follow_up_sent_at'), '')::timestamp,
            lead_payload_bigint("pPayload", 'introduction_sent_by_id'),
            lead_payload_bigint("pPayload", 'follow_up_sent_by_id'),
            NOW(),
            NOW()
        )
        RETURNING id INTO "pId";
    ELSE
        IF "pId" IS NULL THEN
            RAISE EXCEPTION 'pId is required when pType is 2 (update).';
        END IF;

        IF NOT EXISTS (SELECT 1 FROM leads WHERE id = "pId") THEN
            RAISE EXCEPTION 'Lead % was not found.', "pId";
        END IF;

        UPDATE leads SET
            user_id = CASE WHEN "pPayload" ? 'user_id' THEN lead_payload_bigint("pPayload", 'user_id') ELSE user_id END,
            lead_sender_id = CASE WHEN "pPayload" ? 'lead_sender_id' THEN lead_payload_bigint("pPayload", 'lead_sender_id') ELSE lead_sender_id END,
            project_id = CASE WHEN "pPayload" ? 'project_id' THEN lead_payload_bigint("pPayload", 'project_id') ELSE project_id END,
            contractor_id = CASE WHEN "pPayload" ? 'contractor_id' THEN lead_payload_bigint("pPayload", 'contractor_id') ELSE contractor_id END,
            contractor_contact_id = CASE WHEN "pPayload" ? 'contractor_contact_id' THEN lead_payload_bigint("pPayload", 'contractor_contact_id') ELSE contractor_contact_id END,
            introduction_template_id = CASE WHEN "pPayload" ? 'introduction_template_id' THEN lead_payload_bigint("pPayload", 'introduction_template_id') ELSE introduction_template_id END,
            follow_up_template_id = CASE WHEN "pPayload" ? 'follow_up_template_id' THEN lead_payload_bigint("pPayload", 'follow_up_template_id') ELSE follow_up_template_id END,
            source = CASE WHEN "pPayload" ? 'source' THEN COALESCE(lead_payload_text("pPayload", 'source'), source) ELSE source END,
            job_name = CASE WHEN "pPayload" ? 'job_name' THEN lead_payload_text("pPayload", 'job_name') ELSE job_name END,
            city = CASE WHEN "pPayload" ? 'city' THEN lead_payload_text("pPayload", 'city') ELSE city END,
            information = CASE WHEN "pPayload" ? 'information' THEN lead_payload_text("pPayload", 'information') ELSE information END,
            arrival_phone = CASE WHEN "pPayload" ? 'arrival_phone' THEN lead_payload_text("pPayload", 'arrival_phone') ELSE arrival_phone END,
            email_from = CASE WHEN "pPayload" ? 'email_from' THEN lead_payload_text("pPayload", 'email_from') ELSE email_from END,
            email_sent_at = CASE WHEN "pPayload" ? 'email_sent_at' THEN NULLIF(lead_payload_text("pPayload", 'email_sent_at'), '')::timestamp ELSE email_sent_at END,
            email_to = CASE WHEN "pPayload" ? 'email_to' THEN lead_payload_text("pPayload", 'email_to') ELSE email_to END,
            email_cc = CASE WHEN "pPayload" ? 'email_cc' THEN lead_payload_text("pPayload", 'email_cc') ELSE email_cc END,
            email_subject = CASE WHEN "pPayload" ? 'email_subject' THEN lead_payload_text("pPayload", 'email_subject') ELSE email_subject END,
            arrival_website = CASE WHEN "pPayload" ? 'arrival_website' THEN lead_payload_text("pPayload", 'arrival_website') ELSE arrival_website END,
            referred_by = CASE WHEN "pPayload" ? 'referred_by' THEN lead_payload_text("pPayload", 'referred_by') ELSE referred_by END,
            arrival_detail = CASE WHEN "pPayload" ? 'arrival_detail' THEN lead_payload_text("pPayload", 'arrival_detail') ELSE arrival_detail END,
            message = CASE WHEN "pPayload" ? 'message' THEN lead_payload_text("pPayload", 'message') ELSE message END,
            notes = CASE WHEN "pPayload" ? 'notes' THEN lead_payload_text("pPayload", 'notes') ELSE notes END,
            status = CASE WHEN "pPayload" ? 'status' THEN COALESCE(lead_payload_text("pPayload", 'status'), status) ELSE status END,
            received_on = CASE WHEN "pPayload" ? 'received_on' THEN COALESCE(NULLIF(lead_payload_text("pPayload", 'received_on'), '')::date, received_on) ELSE received_on END,
            introduction_sent_at = CASE WHEN "pPayload" ? 'introduction_sent_at' THEN NULLIF(lead_payload_text("pPayload", 'introduction_sent_at'), '')::timestamp ELSE introduction_sent_at END,
            follow_up_sent_at = CASE WHEN "pPayload" ? 'follow_up_sent_at' THEN NULLIF(lead_payload_text("pPayload", 'follow_up_sent_at'), '')::timestamp ELSE follow_up_sent_at END,
            introduction_sent_by_id = CASE WHEN "pPayload" ? 'introduction_sent_by_id' THEN lead_payload_bigint("pPayload", 'introduction_sent_by_id') ELSE introduction_sent_by_id END,
            follow_up_sent_by_id = CASE WHEN "pPayload" ? 'follow_up_sent_by_id' THEN lead_payload_bigint("pPayload", 'follow_up_sent_by_id') ELSE follow_up_sent_by_id END,
            updated_at = NOW()
        WHERE id = "pId";
    END IF;

    IF "pPayload" ? 'details' THEN
        DELETE FROM lead_details WHERE lead_id = "pId";

        IF jsonb_typeof("pPayload" -> 'details') = 'array' THEN
            v_position := 0;
            FOR v_item IN SELECT value FROM jsonb_array_elements("pPayload" -> 'details')
            LOOP
                INSERT INTO lead_details (uuid, lead_id, label, value, position, created_at, updated_at)
                VALUES (
                    COALESCE(NULLIF(v_item ->> 'uuid', '')::uuid, gen_random_uuid()),
                    "pId",
                    COALESCE(NULLIF(btrim(v_item ->> 'label'), ''), 'Information'),
                    COALESCE(v_item ->> 'value', ''),
                    COALESCE(NULLIF(v_item ->> 'position', '')::integer, v_position),
                    NOW(),
                    NOW()
                );
                v_position := v_position + 1;
            END LOOP;
        END IF;
    END IF;

    IF "pPayload" ? 'reminders' OR "pPayload" ? 'follow_ups' THEN
        DELETE FROM lead_reminders WHERE lead_id = "pId";

        IF jsonb_typeof(COALESCE("pPayload" -> 'reminders', "pPayload" -> 'follow_ups')) = 'array' THEN
            FOR v_item IN SELECT value FROM jsonb_array_elements(COALESCE("pPayload" -> 'reminders', "pPayload" -> 'follow_ups'))
            LOOP
                INSERT INTO lead_reminders (
                    uuid, lead_id, user_id, kind, follow_up_type, subject, outcome, note, remind_at, next_on, created_at, updated_at
                ) VALUES (
                    COALESCE(NULLIF(v_item ->> 'uuid', '')::uuid, gen_random_uuid()),
                    "pId",
                    NULLIF(v_item ->> 'user_id', '')::bigint,
                    COALESCE(NULLIF(v_item ->> 'kind', ''), 'follow_up'),
                    NULLIF(btrim(COALESCE(v_item ->> 'type', v_item ->> 'follow_up_type', '')), ''),
                    NULLIF(btrim(COALESCE(v_item ->> 'subject', '')), ''),
                    NULLIF(btrim(COALESCE(v_item ->> 'outcome', '')), ''),
                    NULLIF(btrim(COALESCE(v_item ->> 'note', '')), ''),
                    COALESCE(
                        NULLIF(v_item ->> 'remind_at', '')::timestamp,
                        NULLIF(v_item ->> 'date', '')::timestamp,
                        NOW()
                    ),
                    NULLIF(v_item ->> 'next_on', '')::date,
                    NOW(),
                    NOW()
                );
            END LOOP;
        END IF;
    END IF;

    IF "pPayload" ? 'request_items' THEN
        DELETE FROM lead_request_items WHERE lead_id = "pId";

        IF jsonb_typeof("pPayload" -> 'request_items') = 'array' THEN
            v_position := 0;
            FOR v_item IN SELECT value FROM jsonb_array_elements("pPayload" -> 'request_items')
            LOOP
                IF NULLIF(btrim(COALESCE(v_item ->> 'term', '')), '') IS NULL THEN
                    CONTINUE;
                END IF;

                INSERT INTO lead_request_items (
                    lead_id, term, group_label, excerpt, status, position, created_at, updated_at
                ) VALUES (
                    "pId",
                    v_item ->> 'term',
                    COALESCE(NULLIF(v_item ->> 'group_label', ''), NULLIF(v_item ->> 'group', ''), 'Selected'),
                    COALESCE(NULLIF(v_item ->> 'excerpt', ''), v_item ->> 'term'),
                    COALESCE(NULLIF(v_item ->> 'status', ''), 'pending'),
                    COALESCE(NULLIF(v_item ->> 'position', '')::integer, v_position),
                    NOW(),
                    NOW()
                );
                v_position := v_position + 1;
            END LOOP;
        END IF;
    END IF;
END;
$$;

COMMENT ON PROCEDURE sp_manage_lead(INTEGER, BIGINT, JSONB) IS 'pType 1 insert, 2 update, 3 delete. Saves every lead field and JSON one-to-many details, reminders, and request items.';
