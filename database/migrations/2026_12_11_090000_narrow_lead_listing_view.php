<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('DROP VIEW IF EXISTS lead_listing');
        DB::statement('CREATE ALGORITHM=MERGE VIEW lead_listing AS '.$this->listing());
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('DROP VIEW IF EXISTS lead_listing');
        DB::statement('CREATE VIEW lead_listing AS '.$this->previous());
    }

    private function listing(): string
    {
        return <<<'SQL'
SELECT
    l.id,
    l.uuid,
    l.status,
    l.received_on,
    s.name AS sender_name,
    c.name AS company_name,
    cc.name AS contact_name,
    cc.phone_number AS phone,
    l.job_name,
    l.city,
    cc.email AS email,
    l.arrival_phone,
    l.email_from,
    l.email_to,
    l.email_cc,
    l.email_subject,
    l.arrival_website,
    l.referred_by,
    p.uuid AS project_uuid,
    p.project_number,
    p.name AS project_name
FROM leads l
LEFT JOIN lead_senders s ON s.id = l.lead_sender_id
LEFT JOIN contractors c ON c.id = l.contractor_id
LEFT JOIN contractor_contacts cc ON cc.id = l.contractor_contact_id
LEFT JOIN projects p ON p.id = l.project_id
SQL;
    }

    private function previous(): string
    {
        return <<<'SQL'
SELECT
    l.id, l.uuid, l.lead_sender_id, s.name AS sender_name, l.contractor_id, c.name AS company_name,
    c.role AS party_role, l.contractor_contact_id, cc.name AS contact_name, cc.email AS email,
    cc.phone_number AS phone, l.source, l.job_name, l.city, l.information, l.arrival_phone,
    l.email_from, l.email_sent_at, l.email_to, l.email_cc, l.email_subject, l.arrival_website,
    l.referred_by, l.arrival_detail, l.status, l.received_on, l.project_id, l.updated_at,
    u.name AS recorded_by, p.uuid AS project_uuid, p.project_number, p.name AS project_name
FROM leads l
LEFT JOIN lead_senders s ON s.id = l.lead_sender_id
LEFT JOIN users u ON u.id = l.user_id
LEFT JOIN projects p ON p.id = l.project_id
LEFT JOIN contractors c ON c.id = l.contractor_id
LEFT JOIN contractor_contacts cc ON cc.id = l.contractor_contact_id
SQL;
    }
};
