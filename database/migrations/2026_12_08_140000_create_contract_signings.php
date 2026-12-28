<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contract_signings', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('project_control_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_contract_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('recipient_name');
            $table->string('recipient_email');
            $table->string('title');
            $table->text('conditions');
            $table->json('payment_terms');
            $table->string('status', 16)->default('draft');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->string('signer_name')->nullable();
            $table->longText('signature')->nullable();
            $table->timestamps();

            $table->index(['project_control_id', 'status']);
        });

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('DROP VIEW IF EXISTS contract_signing_records');
        DB::statement(<<<'SQL'
CREATE VIEW contract_signing_records AS
SELECT
    id,
    uuid,
    project_control_id,
    project_contract_id,
    user_id,
    recipient_name,
    recipient_email,
    title,
    conditions,
    payment_terms,
    status,
    sent_at,
    signed_at,
    signer_name,
    signature,
    created_at,
    updated_at
FROM contract_signings
SQL);
        DB::statement('DROP VIEW IF EXISTS contract_signing_listing');
        DB::statement(<<<'SQL'
CREATE VIEW contract_signing_listing AS
SELECT
    s.id,
    s.uuid,
    s.title,
    s.recipient_name,
    s.recipient_email,
    s.status,
    s.sent_at,
    s.signed_at,
    s.updated_at,
    j.job_code,
    j.name AS job_name,
    j.customer,
    u.name AS author_name
FROM contract_signings s
JOIN project_controls j ON j.id = s.project_control_id
LEFT JOIN users u ON u.id = s.user_id
SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('DROP VIEW IF EXISTS contract_signing_listing');
            DB::statement('DROP VIEW IF EXISTS contract_signing_records');
        }

        Schema::dropIfExists('contract_signings');
    }
};
