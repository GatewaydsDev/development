<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contract_signings', function (Blueprint $table) {
            $table->foreignId('email_template_id')->nullable()->after('user_id')->constrained('contact_directory_email_templates')->nullOnDelete();
            $table->string('email_subject')->nullable()->after('title');
            $table->longText('email_body')->nullable()->after('email_subject');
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
    email_template_id,
    recipient_name,
    recipient_email,
    title,
    email_subject,
    email_body,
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
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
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
        }

        Schema::table('contract_signings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('email_template_id');
            $table->dropColumn(['email_subject', 'email_body']);
        });
    }
};
