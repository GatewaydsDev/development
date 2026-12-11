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
            if (! Schema::hasColumn('leads', 'introduction_sent_by_id')) {
                $table->foreignId('introduction_sent_by_id')->nullable()->after('introduction_sent_at')->constrained('users')->nullOnDelete();
            }

            if (! Schema::hasColumn('leads', 'follow_up_sent_by_id')) {
                $table->foreignId('follow_up_sent_by_id')->nullable()->after('follow_up_sent_at')->constrained('users')->nullOnDelete();
            }
        });

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('DROP VIEW IF EXISTS lead_listing');
        DB::statement('DROP VIEW IF EXISTS lead_records');
        DB::statement('CREATE VIEW lead_records AS '.$this->records());
        DB::statement('CREATE ALGORITHM=MERGE VIEW lead_listing AS '.$this->listing());
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('DROP VIEW IF EXISTS lead_listing');
            DB::statement('DROP VIEW IF EXISTS lead_records');
        }

        Schema::table('leads', function (Blueprint $table): void {
            if (Schema::hasColumn('leads', 'follow_up_sent_by_id')) {
                $table->dropConstrainedForeignId('follow_up_sent_by_id');
            }

            if (Schema::hasColumn('leads', 'introduction_sent_by_id')) {
                $table->dropConstrainedForeignId('introduction_sent_by_id');
            }
        });

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('CREATE VIEW lead_records AS '.$this->records(false));
        DB::statement('CREATE ALGORITHM=MERGE VIEW lead_listing AS '.$this->listing(false));
    }

    private function records(bool $sender = true): string
    {
        $senderColumns = $sender ? ', introduction_sent_by_id, follow_up_sent_by_id' : '';

        return <<<SQL
SELECT
    id, uuid, user_id, lead_sender_id, project_id, contractor_id, contractor_contact_id,
    introduction_template_id, follow_up_template_id, source, job_name, city, information,
    arrival_phone, email_from, email_sent_at, email_to, email_cc, email_subject,
    arrival_website, referred_by, arrival_detail, message, notes, status, received_on,
    created_at, updated_at, introduction_sent_at, follow_up_sent_at{$senderColumns}
FROM leads
SQL;
    }

    private function listing(bool $sender = true): string
    {
        $senderColumns = $sender
            ? ', iu.name AS introduction_sent_by, fu.name AS follow_up_sent_by'
            : '';
        $senderJoins = $sender
            ? <<<'SQL'

LEFT JOIN users iu ON iu.id = l.introduction_sent_by_id
LEFT JOIN users fu ON fu.id = l.follow_up_sent_by_id
SQL
            : '';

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
    p.name AS project_name,
    l.introduction_sent_at,
    l.follow_up_sent_at{$senderColumns}
FROM leads l
LEFT JOIN lead_senders s ON s.id = l.lead_sender_id
LEFT JOIN contractors c ON c.id = l.contractor_id
LEFT JOIN contractor_contacts cc ON cc.id = l.contractor_contact_id
LEFT JOIN projects p ON p.id = l.project_id{$senderJoins}
SQL;
    }
};
