<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            foreach (['lead_form', 'lead_listing', 'lead_records'] as $name) {
                DB::statement('DROP VIEW IF EXISTS '.$name);
            }
        }

        Schema::table('leads', function (Blueprint $table) {
            $table->string('arrival_phone', 50)->nullable()->after('information');
            $table->text('email_from')->nullable()->after('arrival_phone');
            $table->dateTime('email_sent_at')->nullable()->after('email_from');
            $table->text('email_to')->nullable()->after('email_sent_at');
            $table->text('email_cc')->nullable()->after('email_to');
            $table->string('arrival_website')->nullable()->after('email_subject');
            $table->string('referred_by')->nullable()->after('arrival_website');
            $table->text('arrival_detail')->nullable()->after('referred_by');
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->text('email_subject')->nullable()->change();
        });

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach ($this->views() as $name => $select) {
            DB::statement('CREATE VIEW '.$name.' AS '.$select);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            foreach (['lead_form', 'lead_listing', 'lead_records'] as $name) {
                DB::statement('DROP VIEW IF EXISTS '.$name);
            }
        }

        Schema::table('leads', function (Blueprint $table) {
            $table->dropColumn([
                'arrival_phone',
                'email_from',
                'email_sent_at',
                'email_to',
                'email_cc',
                'arrival_website',
                'referred_by',
                'arrival_detail',
            ]);
        });

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement(<<<'SQL'
CREATE VIEW lead_records AS
SELECT
    id, uuid, user_id, lead_sender_id, project_id, contractor_id, contractor_contact_id,
    source, job_name, city, information, email_subject, message, notes, status, received_on,
    created_at, updated_at
FROM leads
SQL);
        DB::statement(<<<'SQL'
CREATE VIEW lead_listing AS
SELECT
    l.id, l.uuid, l.lead_sender_id, s.name AS sender_name, l.contractor_id, c.name AS company_name,
    c.role AS party_role, l.contractor_contact_id, cc.name AS contact_name, cc.email AS email,
    cc.phone_number AS phone, l.source, l.job_name, l.city, l.information, l.email_subject, l.status,
    l.received_on, l.project_id, l.updated_at, u.name AS recorded_by, p.uuid AS project_uuid,
    p.project_number, p.name AS project_name
FROM leads l
LEFT JOIN lead_senders s ON s.id = l.lead_sender_id
LEFT JOIN users u ON u.id = l.user_id
LEFT JOIN projects p ON p.id = l.project_id
LEFT JOIN contractors c ON c.id = l.contractor_id
LEFT JOIN contractor_contacts cc ON cc.id = l.contractor_contact_id
SQL);
        DB::statement(<<<'SQL'
CREATE VIEW lead_form AS
SELECT
    l.id, l.uuid, l.user_id, l.lead_sender_id, s.name AS sender_name, l.project_id, l.contractor_id,
    c.name AS company_name, c.role AS party_role, l.contractor_contact_id, cc.name AS contact_name,
    cc.email AS email, cc.phone_number AS phone, l.source, l.job_name, l.city, l.information,
    l.email_subject, l.message, l.notes, l.status, l.received_on, l.created_at, l.updated_at,
    u.name AS recorded_by, p.uuid AS project_uuid, p.project_number, p.name AS project_name
FROM leads l
LEFT JOIN lead_senders s ON s.id = l.lead_sender_id
LEFT JOIN users u ON u.id = l.user_id
LEFT JOIN projects p ON p.id = l.project_id
LEFT JOIN contractors c ON c.id = l.contractor_id
LEFT JOIN contractor_contacts cc ON cc.id = l.contractor_contact_id
SQL);
    }

    /**
     * @return array<string, string>
     */
    private function views(): array
    {
        return [
            'lead_records' => <<<'SQL'
SELECT
    id,
    uuid,
    user_id,
    lead_sender_id,
    project_id,
    contractor_id,
    contractor_contact_id,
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
    updated_at
FROM leads
SQL,
            'lead_listing' => <<<'SQL'
SELECT
    l.id,
    l.uuid,
    l.lead_sender_id,
    s.name AS sender_name,
    l.contractor_id,
    c.name AS company_name,
    c.role AS party_role,
    l.contractor_contact_id,
    cc.name AS contact_name,
    cc.email AS email,
    cc.phone_number AS phone,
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
    l.status,
    l.received_on,
    l.project_id,
    l.updated_at,
    u.name AS recorded_by,
    p.uuid AS project_uuid,
    p.project_number,
    p.name AS project_name
FROM leads l
LEFT JOIN lead_senders s ON s.id = l.lead_sender_id
LEFT JOIN users u ON u.id = l.user_id
LEFT JOIN projects p ON p.id = l.project_id
LEFT JOIN contractors c ON c.id = l.contractor_id
LEFT JOIN contractor_contacts cc ON cc.id = l.contractor_contact_id
SQL,
            'lead_form' => <<<'SQL'
SELECT
    l.id,
    l.uuid,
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
    l.created_at,
    l.updated_at,
    u.name AS recorded_by,
    p.uuid AS project_uuid,
    p.project_number,
    p.name AS project_name
FROM leads l
LEFT JOIN lead_senders s ON s.id = l.lead_sender_id
LEFT JOIN users u ON u.id = l.user_id
LEFT JOIN projects p ON p.id = l.project_id
LEFT JOIN contractors c ON c.id = l.contractor_id
LEFT JOIN contractor_contacts cc ON cc.id = l.contractor_contact_id
SQL,
        ];
    }
};
