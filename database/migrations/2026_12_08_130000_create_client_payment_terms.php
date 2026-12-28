<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_payment_terms', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('client_company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_contract_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('label');
            $table->decimal('amount', 12, 2);
            $table->date('due_on');
            $table->boolean('automatic')->default(false);
            $table->string('status', 16)->default('scheduled');
            $table->string('message')->nullable();
            $table->timestamps();

            $table->index(['client_company_id', 'due_on', 'status']);
        });

        Schema::table('client_payments', function (Blueprint $table) {
            $table->foreignId('client_payment_term_id')
                ->nullable()
                ->after('client_payment_method_id')
                ->constrained('client_payment_terms')
                ->nullOnDelete();
        });

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('DROP VIEW IF EXISTS client_payment_records');
        DB::statement('CREATE VIEW client_payment_records AS '.$this->paymentRecords());
        DB::statement('DROP VIEW IF EXISTS client_payment_term_records');
        DB::statement('CREATE VIEW client_payment_term_records AS '.$this->termRecords());
        DB::statement('DROP VIEW IF EXISTS project_contract_listing');
        DB::statement('CREATE VIEW project_contract_listing AS '.$this->contractListing());
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('DROP VIEW IF EXISTS project_contract_listing');
            DB::statement('DROP VIEW IF EXISTS client_payment_term_records');
            DB::statement('DROP VIEW IF EXISTS client_payment_records');
            DB::statement('CREATE VIEW client_payment_records AS '.$this->paymentRecords(false));
        }

        Schema::table('client_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('client_payment_term_id');
        });

        Schema::dropIfExists('client_payment_terms');
    }

    private function paymentRecords(bool $withTerm = true): string
    {
        $term = $withTerm ? "\n    client_payment_term_id," : '';

        return <<<SQL
SELECT
    id,
    uuid,
    client_company_id,
    client_payment_method_id,{$term}
    user_id,
    amount,
    description,
    status,
    transaction_id,
    message,
    created_at,
    updated_at
FROM client_payments
SQL;
    }

    private function termRecords(): string
    {
        return <<<'SQL'
SELECT
    id,
    uuid,
    client_company_id,
    project_contract_id,
    user_id,
    label,
    amount,
    due_on,
    automatic,
    status,
    message,
    created_at,
    updated_at
FROM client_payment_terms
SQL;
    }

    private function contractListing(): string
    {
        return <<<'SQL'
SELECT
    c.id,
    c.uuid,
    c.project_id,
    c.title,
    c.status,
    c.signed_on,
    c.updated_at,
    p.name AS project_name,
    p.project_number,
    p.uuid AS project_uuid,
    cc.name AS company_name,
    (SELECT COUNT(*) FROM client_payment_terms t WHERE t.project_contract_id = c.id) AS term_count,
    (SELECT COALESCE(SUM(t.amount), 0) FROM client_payment_terms t WHERE t.project_contract_id = c.id) AS term_total
FROM project_contracts c
JOIN projects p ON p.id = c.project_id
LEFT JOIN client_companies cc ON cc.id = p.client_company_id
SQL;
    }
};
