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
            $table->unsignedBigInteger('introduction_template_id')->nullable()->after('contractor_contact_id');
            $table->unsignedBigInteger('follow_up_template_id')->nullable()->after('introduction_template_id');
        });

        Schema::create('lead_reminders', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20);
            $table->text('note')->nullable();
            $table->dateTime('remind_at');
            $table->timestamps();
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
        Schema::dropIfExists('lead_reminders');

        if (DB::getDriverName() === 'mysql') {
            foreach (['lead_form', 'lead_listing', 'lead_records'] as $name) {
                DB::statement('DROP VIEW IF EXISTS '.$name);
            }
        }

        Schema::table('leads', function (Blueprint $table) {
            $table->dropColumn(['introduction_template_id', 'follow_up_template_id']);
        });

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach ($this->previousViews() as $name => $select) {
            DB::statement('CREATE VIEW '.$name.' AS '.$select);
        }
    }

    /**
     * @return array<string, string>
     */
    private function views(): array
    {
        $records = <<<'SQL'
SELECT
    id, uuid, user_id, lead_sender_id, project_id, contractor_id, contractor_contact_id,
    introduction_template_id, follow_up_template_id, source, job_name, city, information,
    arrival_phone, email_from, email_sent_at, email_to, email_cc, email_subject,
    arrival_website, referred_by, arrival_detail, message, notes, status, received_on,
    created_at, updated_at
FROM leads
SQL;

        $listing = <<<'SQL'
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

        $form = <<<'SQL'
SELECT
    l.id, l.uuid, l.user_id, l.lead_sender_id, s.name AS sender_name, l.project_id, l.contractor_id,
    c.name AS company_name, c.role AS party_role, l.contractor_contact_id, cc.name AS contact_name,
    cc.email AS email, cc.phone_number AS phone, l.introduction_template_id, l.follow_up_template_id,
    l.source, l.job_name, l.city, l.information, l.arrival_phone, l.email_from, l.email_sent_at,
    l.email_to, l.email_cc, l.email_subject, l.arrival_website, l.referred_by, l.arrival_detail,
    l.message, l.notes, l.status, l.received_on, l.created_at, l.updated_at, u.name AS recorded_by,
    p.uuid AS project_uuid, p.project_number, p.name AS project_name
FROM leads l
LEFT JOIN lead_senders s ON s.id = l.lead_sender_id
LEFT JOIN users u ON u.id = l.user_id
LEFT JOIN projects p ON p.id = l.project_id
LEFT JOIN contractors c ON c.id = l.contractor_id
LEFT JOIN contractor_contacts cc ON cc.id = l.contractor_contact_id
SQL;

        return [
            'lead_records' => $records,
            'lead_listing' => $listing,
            'lead_form' => $form,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function previousViews(): array
    {
        return [
            'lead_records' => <<<'SQL'
SELECT
    id, uuid, user_id, lead_sender_id, project_id, contractor_id, contractor_contact_id,
    source, job_name, city, information, arrival_phone, email_from, email_sent_at, email_to,
    email_cc, email_subject, arrival_website, referred_by, arrival_detail, message, notes,
    status, received_on, created_at, updated_at
FROM leads
SQL,
            'lead_listing' => $this->views()['lead_listing'],
            'lead_form' => <<<'SQL'
SELECT
    l.id, l.uuid, l.user_id, l.lead_sender_id, s.name AS sender_name, l.project_id, l.contractor_id,
    c.name AS company_name, c.role AS party_role, l.contractor_contact_id, cc.name AS contact_name,
    cc.email AS email, cc.phone_number AS phone, l.source, l.job_name, l.city, l.information,
    l.arrival_phone, l.email_from, l.email_sent_at, l.email_to, l.email_cc, l.email_subject,
    l.arrival_website, l.referred_by, l.arrival_detail, l.message, l.notes, l.status, l.received_on,
    l.created_at, l.updated_at, u.name AS recorded_by, p.uuid AS project_uuid, p.project_number,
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
