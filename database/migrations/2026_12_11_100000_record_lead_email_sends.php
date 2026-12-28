<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table): void {
            if (! Schema::hasColumn('leads', 'introduction_sent_at')) {
                $table->timestamp('introduction_sent_at')->nullable();
            }

            if (! Schema::hasColumn('leads', 'follow_up_sent_at')) {
                $table->timestamp('follow_up_sent_at')->nullable();
            }
        });

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('DROP VIEW IF EXISTS lead_form');
        DB::statement('DROP VIEW IF EXISTS lead_listing');
        DB::statement('DROP VIEW IF EXISTS lead_records');
        DB::statement('CREATE VIEW lead_records AS '.$this->records());
        DB::statement('CREATE ALGORITHM=MERGE VIEW lead_listing AS '.$this->listing());
        DB::statement('CREATE VIEW lead_form AS '.$this->form());
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('DROP VIEW IF EXISTS lead_form');
            DB::statement('DROP VIEW IF EXISTS lead_listing');
            DB::statement('DROP VIEW IF EXISTS lead_records');
        }

        Schema::table('leads', function (Blueprint $table): void {
            if (Schema::hasColumn('leads', 'follow_up_sent_at')) {
                $table->dropColumn('follow_up_sent_at');
            }

            if (Schema::hasColumn('leads', 'introduction_sent_at')) {
                $table->dropColumn('introduction_sent_at');
            }
        });

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('CREATE VIEW lead_records AS '.$this->records(false));
        DB::statement('CREATE ALGORITHM=MERGE VIEW lead_listing AS '.$this->listing(false));
        DB::statement('CREATE VIEW lead_form AS '.$this->form(false));
    }

    private function records(bool $sent = true): string
    {
        $sentColumns = $sent ? ', introduction_sent_at, follow_up_sent_at' : '';

        return <<<SQL
SELECT
    id, uuid, user_id, lead_sender_id, project_id, contractor_id, contractor_contact_id,
    introduction_template_id, follow_up_template_id, source, job_name, city, information,
    arrival_phone, email_from, email_sent_at, email_to, email_cc, email_subject,
    arrival_website, referred_by, arrival_detail, message, notes, status, received_on,
    created_at, updated_at{$sentColumns}
FROM leads
SQL;
    }

    private function listing(bool $sent = true): string
    {
        $sentColumns = $sent ? ', l.introduction_sent_at, l.follow_up_sent_at' : '';

        return <<<SQL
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
    p.name AS project_name{$sentColumns}
FROM leads l
LEFT JOIN lead_senders s ON s.id = l.lead_sender_id
LEFT JOIN contractors c ON c.id = l.contractor_id
LEFT JOIN contractor_contacts cc ON cc.id = l.contractor_contact_id
LEFT JOIN projects p ON p.id = l.project_id
SQL;
    }

    private function form(bool $sent = true): string
    {
        $sentColumns = $sent ? 'l.introduction_sent_at, l.follow_up_sent_at, ' : '';

        return <<<SQL
SELECT
    l.id, l.uuid, l.user_id, l.lead_sender_id, s.name AS sender_name, l.project_id, l.contractor_id,
    c.name AS company_name, c.role AS party_role, l.contractor_contact_id, cc.name AS contact_name,
    cc.email AS email, cc.phone_number AS phone, l.introduction_template_id, l.follow_up_template_id,
    {$sentColumns}l.source, l.job_name, l.city, l.information, l.arrival_phone, l.email_from, l.email_sent_at,
    l.email_to, l.email_cc, l.email_subject, l.arrival_website, l.referred_by, l.arrival_detail,
    l.message, l.notes, l.status, l.received_on, l.created_at, l.updated_at, u.name AS recorded_by,
    p.uuid AS project_uuid, p.project_number, p.name AS project_name,
    COALESCE((
        SELECT JSON_ARRAYAGG(
            JSON_OBJECT(
                'uuid', r.uuid,
                'kind', r.kind,
                'date', DATE_FORMAT(r.remind_at, '%Y-%m-%d'),
                'type', r.follow_up_type,
                'subject', r.subject,
                'outcome', r.outcome,
                'note', r.note,
                'next_on', DATE_FORMAT(r.next_on, '%Y-%m-%d')
            )
        )
        FROM lead_reminders r
        WHERE r.lead_id = l.id
    ), JSON_ARRAY()) AS reminders
FROM leads l
LEFT JOIN lead_senders s ON s.id = l.lead_sender_id
LEFT JOIN users u ON u.id = l.user_id
LEFT JOIN projects p ON p.id = l.project_id
LEFT JOIN contractors c ON c.id = l.contractor_id
LEFT JOIN contractor_contacts cc ON cc.id = l.contractor_contact_id
SQL;
    }
};
