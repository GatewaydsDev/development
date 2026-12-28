<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lead_senders', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name');
            $table->timestamps();

            $table->unique('name');
        });

        if (DB::getDriverName() === 'mysql') {
            foreach (['lead_form', 'lead_listing', 'lead_records', 'lead_project_choices'] as $name) {
                DB::statement('DROP VIEW IF EXISTS '.$name);
            }
        }

        Schema::table('leads', function (Blueprint $table) {
            $table->foreignId('lead_sender_id')->nullable()->after('user_id')->constrained('lead_senders')->nullOnDelete();
            $table->foreignId('contractor_id')->nullable()->after('project_id')->constrained()->nullOnDelete();
            $table->foreignId('contractor_contact_id')->nullable()->after('contractor_id')->constrained('contractor_contacts')->nullOnDelete();
        });

        if (Schema::hasColumn('leads', 'contact_name')) {
            DB::table('leads')->orderBy('id')->lazy()->each(function (object $lead): void {
                $name = trim((string) ($lead->contact_name ?? ''));

                if ($name === '') {
                    return;
                }

                $senderId = DB::table('lead_senders')
                    ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                    ->value('id');

                if ($senderId === null) {
                    $senderId = DB::table('lead_senders')->insertGetId([
                        'uuid' => (string) Str::uuid(),
                        'name' => $name,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                DB::table('leads')->where('id', $lead->id)->update([
                    'lead_sender_id' => $senderId,
                ]);
            });

            Schema::table('leads', function (Blueprint $table) {
                $table->dropColumn(['contact_name', 'company_name', 'email', 'phone']);
            });
        }

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach ($this->views() as $name => $select) {
            DB::statement('DROP VIEW IF EXISTS '.$name);
            DB::statement('CREATE VIEW '.$name.' AS '.$select);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            foreach (array_reverse(array_keys($this->views())) as $name) {
                DB::statement('DROP VIEW IF EXISTS '.$name);
            }
        }

        Schema::table('leads', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lead_sender_id');
            $table->dropConstrainedForeignId('contractor_id');
            $table->dropConstrainedForeignId('contractor_contact_id');
            $table->string('contact_name')->nullable();
            $table->string('company_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 50)->nullable();
        });

        Schema::dropIfExists('lead_senders');
    }

    /**
     * @return array<string, string>
     */
    private function views(): array
    {
        return [
            'lead_sender_records' => <<<'SQL'
SELECT
    id,
    uuid,
    name,
    created_at,
    updated_at
FROM lead_senders
SQL,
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
            'lead_project_choices' => <<<'SQL'
SELECT
    id,
    uuid,
    project_number,
    name
FROM projects
SQL,
            'lead_contractor_choices' => <<<'SQL'
SELECT
    c.id,
    c.name,
    c.role,
    cc.name AS contact_name,
    cc.email,
    cc.phone_number
FROM contractors c
LEFT JOIN contractor_contacts cc ON cc.id = (
    SELECT id
    FROM contractor_contacts
    WHERE contractor_id = c.id
    ORDER BY is_primary DESC, id ASC
    LIMIT 1
)
SQL,
        ];
    }
};
