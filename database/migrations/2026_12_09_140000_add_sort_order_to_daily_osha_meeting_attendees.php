<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('daily_osha_meeting_attendees', function (Blueprint $table) {
            $table->unsignedSmallInteger('sort_order')->default(0)->after('daily_osha_meeting_id');
        });

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('DROP VIEW IF EXISTS v_daily_osha_meeting_attendees');
        DB::statement('DROP VIEW IF EXISTS v_daily_osha_meeting_attendee_crud');
        DB::statement('CREATE VIEW v_daily_osha_meeting_attendee_crud AS '.$this->crudView());
        DB::statement('CREATE VIEW v_daily_osha_meeting_attendees AS '.$this->listingView());
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('DROP VIEW IF EXISTS v_daily_osha_meeting_attendees');
            DB::statement('DROP VIEW IF EXISTS v_daily_osha_meeting_attendee_crud');
        }

        Schema::table('daily_osha_meeting_attendees', function (Blueprint $table) {
            $table->dropColumn('sort_order');
        });

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('CREATE VIEW v_daily_osha_meeting_attendee_crud AS SELECT id, uuid, daily_osha_meeting_id, employee_id, employee_name, signature_data, signed_at, created_at, updated_at FROM daily_osha_meeting_attendees');
        DB::statement('CREATE VIEW v_daily_osha_meeting_attendees AS '.$this->previousListingView());
    }

    private function previousListingView(): string
    {
        return <<<'SQL'
SELECT
    a.id,
    a.uuid,
    a.daily_osha_meeting_id,
    m.uuid AS meeting_uuid,
    m.meeting_date,
    m.meeting_time,
    m.project_id,
    p.project_number,
    p.name AS project_name,
    m.foreman_id,
    f.name AS foreman_name,
    m.osha_section_id,
    s.title AS topic_title,
    s.osha_code,
    m.installation_type,
    a.employee_id,
    e.uuid AS employee_uuid,
    a.employee_name,
    a.signature_data,
    CASE
        WHEN a.signature_data IS NOT NULL AND a.signature_data <> '' THEN 1
        ELSE 0
    END AS has_signature,
    a.signed_at,
    a.created_at,
    a.updated_at
FROM daily_osha_meeting_attendees a
INNER JOIN daily_osha_meetings m ON m.id = a.daily_osha_meeting_id
LEFT JOIN projects p ON p.id = m.project_id
LEFT JOIN users f ON f.id = m.foreman_id
LEFT JOIN osha_sections s ON s.id = m.osha_section_id AND s.deleted_at IS NULL
LEFT JOIN employees e ON e.id = a.employee_id
SQL;
    }

    private function crudView(): string
    {
        return <<<'SQL'
SELECT
    id,
    uuid,
    daily_osha_meeting_id,
    sort_order,
    employee_id,
    employee_name,
    signature_data,
    signed_at,
    created_at,
    updated_at
FROM daily_osha_meeting_attendees
SQL;
    }

    private function listingView(): string
    {
        return <<<'SQL'
SELECT
    a.id,
    a.uuid,
    a.daily_osha_meeting_id,
    a.sort_order,
    m.uuid AS meeting_uuid,
    m.meeting_date,
    m.meeting_time,
    m.project_id,
    p.project_number,
    p.name AS project_name,
    m.foreman_id,
    f.name AS foreman_name,
    m.osha_section_id,
    s.title AS topic_title,
    s.osha_code,
    m.installation_type,
    a.employee_id,
    e.uuid AS employee_uuid,
    a.employee_name,
    a.signature_data,
    CASE
        WHEN a.signature_data IS NOT NULL AND a.signature_data <> '' THEN 1
        ELSE 0
    END AS has_signature,
    a.signed_at,
    a.created_at,
    a.updated_at
FROM daily_osha_meeting_attendees a
INNER JOIN daily_osha_meetings m ON m.id = a.daily_osha_meeting_id
LEFT JOIN projects p ON p.id = m.project_id
LEFT JOIN users f ON f.id = m.foreman_id
LEFT JOIN osha_sections s ON s.id = m.osha_section_id AND s.deleted_at IS NULL
LEFT JOIN employees e ON e.id = a.employee_id
SQL;
    }
};
