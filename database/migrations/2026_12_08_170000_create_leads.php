<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('contact_name');
            $table->string('company_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('source', 32);
            $table->string('job_name')->nullable();
            $table->string('city')->nullable();
            $table->text('message')->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 32)->default('new');
            $table->date('received_on');
            $table->timestamps();

            $table->index(['status', 'received_on']);
        });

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

        Schema::dropIfExists('leads');
    }

    /**
     * lead_records is one table, so MySQL can insert, update, and delete through it.
     * The listing, form, and project choice views are read-only.
     *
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
    project_id,
    contact_name,
    company_name,
    email,
    phone,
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
    l.contact_name,
    l.company_name,
    l.email,
    l.phone,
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
LEFT JOIN users u ON u.id = l.user_id
LEFT JOIN projects p ON p.id = l.project_id
SQL,
            'lead_form' => <<<'SQL'
SELECT
    l.id,
    l.uuid,
    l.user_id,
    l.project_id,
    l.contact_name,
    l.company_name,
    l.email,
    l.phone,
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
LEFT JOIN users u ON u.id = l.user_id
LEFT JOIN projects p ON p.id = l.project_id
SQL,
            'lead_project_choices' => <<<'SQL'
SELECT
    id,
    uuid,
    project_number,
    name
FROM projects
SQL,
        ];
    }
};
