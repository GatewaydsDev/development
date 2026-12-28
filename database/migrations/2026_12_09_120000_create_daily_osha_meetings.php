<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Daily OSHA meetings and the signatures collected from the crew.
 *
 * Reads use the joined views v_daily_osha_meetings and v_daily_osha_meeting_attendees.
 * Writes do not go through those joins. MySQL rejects INSERT, UPDATE, and DELETE on a
 * view that joins other tables, so v_daily_osha_meeting_crud and
 * v_daily_osha_meeting_attendee_crud each select one base table and stay updatable.
 * DailyOshaMeetingWriter saves the meeting and its attendees together inside
 * DB::transaction(), which is the CRUD path instead of a multi-table trigger.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_osha_meetings', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->date('meeting_date');
            $table->time('meeting_time')->nullable();
            $table->foreignId('project_id')->constrained('projects')->restrictOnDelete();
            $table->foreignId('foreman_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('osha_section_id')->constrained('osha_sections')->restrictOnDelete();
            $table->string('installation_type')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('meeting_date');
            $table->index(['project_id', 'meeting_date']);
        });

        Schema::create('daily_osha_meeting_attendees', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('daily_osha_meeting_id')->constrained('daily_osha_meetings')->cascadeOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('employee_name');
            $table->longText('signature_data');
            $table->timestamp('signed_at')->nullable();
            $table->timestamps();

            $table->index(['daily_osha_meeting_id', 'employee_id'], 'osha_meeting_attendee_employee_idx');
        });

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach ($this->views() as $name => $select) {
            DB::statement('CREATE OR REPLACE VIEW '.$name.' AS '.$select);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            foreach (array_keys($this->views()) as $name) {
                DB::statement('DROP VIEW IF EXISTS '.$name);
            }
        }

        Schema::dropIfExists('daily_osha_meeting_attendees');
        Schema::dropIfExists('daily_osha_meetings');
    }

    /**
     * @return array<string, string>
     */
    private function views(): array
    {
        return [
            'v_daily_osha_meeting_crud' => <<<'SQL'
SELECT
    id,
    uuid,
    meeting_date,
    meeting_time,
    project_id,
    foreman_id,
    osha_section_id,
    installation_type,
    notes,
    created_by,
    created_at,
    updated_at
FROM daily_osha_meetings
SQL,
            'v_daily_osha_meeting_attendee_crud' => <<<'SQL'
SELECT
    id,
    uuid,
    daily_osha_meeting_id,
    employee_id,
    employee_name,
    signature_data,
    signed_at,
    created_at,
    updated_at
FROM daily_osha_meeting_attendees
SQL,
            'v_daily_osha_meetings' => <<<'SQL'
SELECT
    m.id,
    m.uuid,
    m.meeting_date,
    m.meeting_time,
    m.project_id,
    p.uuid AS project_uuid,
    p.project_number,
    p.name AS project_name,
    m.foreman_id,
    f.name AS foreman_name,
    m.osha_section_id,
    s.uuid AS osha_section_uuid,
    s.title AS topic_title,
    s.osha_code,
    m.installation_type,
    m.notes,
    m.created_by,
    cb.name AS created_by_name,
    (
        SELECT COUNT(*)
        FROM daily_osha_meeting_attendees a
        WHERE a.daily_osha_meeting_id = m.id
    ) AS attendee_count,
    (
        SELECT COUNT(*)
        FROM daily_osha_meeting_attendees a
        WHERE a.daily_osha_meeting_id = m.id
          AND a.signature_data IS NOT NULL
          AND a.signature_data <> ''
    ) AS signed_count,
    m.created_at,
    m.updated_at
FROM daily_osha_meetings m
LEFT JOIN projects p ON p.id = m.project_id
LEFT JOIN users f ON f.id = m.foreman_id
LEFT JOIN osha_sections s ON s.id = m.osha_section_id AND s.deleted_at IS NULL
LEFT JOIN users cb ON cb.id = m.created_by
SQL,
            'v_daily_osha_meeting_attendees' => <<<'SQL'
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
SQL,
        ];
    }
};
