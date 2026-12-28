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
            DB::statement('DROP VIEW IF EXISTS lead_form');
        }

        if (! Schema::hasColumn('lead_reminders', 'follow_up_type')) {
            Schema::table('lead_reminders', function (Blueprint $table) {
                $table->string('follow_up_type', 40)->nullable()->after('kind');
                $table->string('subject')->nullable()->after('follow_up_type');
                $table->string('outcome', 40)->nullable()->after('subject');
                $table->date('next_on')->nullable()->after('remind_at');
            });
        }

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('CREATE VIEW lead_form AS '.$this->form(true));
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('DROP VIEW IF EXISTS lead_form');
        }

        Schema::table('lead_reminders', function (Blueprint $table) {
            $table->dropColumn(['follow_up_type', 'subject', 'outcome', 'next_on']);
        });

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('CREATE VIEW lead_form AS '.$this->form(false));
    }

    private function form(bool $withReminders): string
    {
        $reminders = $withReminders ? <<<'SQL'
,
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
SQL
            : '';

        return <<<SQL
SELECT
    l.id, l.uuid, l.user_id, l.lead_sender_id, s.name AS sender_name, l.project_id, l.contractor_id,
    c.name AS company_name, c.role AS party_role, l.contractor_contact_id, cc.name AS contact_name,
    cc.email AS email, cc.phone_number AS phone, l.introduction_template_id, l.follow_up_template_id,
    l.source, l.job_name, l.city, l.information, l.arrival_phone, l.email_from, l.email_sent_at,
    l.email_to, l.email_cc, l.email_subject, l.arrival_website, l.referred_by, l.arrival_detail,
    l.message, l.notes, l.status, l.received_on, l.created_at, l.updated_at, u.name AS recorded_by,
    p.uuid AS project_uuid, p.project_number, p.name AS project_name{$reminders}
FROM leads l
LEFT JOIN lead_senders s ON s.id = l.lead_sender_id
LEFT JOIN users u ON u.id = l.user_id
LEFT JOIN projects p ON p.id = l.project_id
LEFT JOIN contractors c ON c.id = l.contractor_id
LEFT JOIN contractor_contacts cc ON cc.id = l.contractor_contact_id
SQL;
    }
};
