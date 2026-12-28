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
            DB::statement('DROP VIEW IF EXISTS client_payment_listing');
            DB::statement('DROP VIEW IF EXISTS client_payment_records');
            DB::statement('DROP VIEW IF EXISTS client_payment_method_records');
        }

        Schema::table('push_subscriptions', function (Blueprint $table): void {
            $table->text('public_key')->change();
            $table->text('auth_token')->change();
        });

        Schema::table('client_payment_methods', function (Blueprint $table): void {
            $table->text('customer_profile_id')->change();
            $table->text('payment_profile_id')->change();
        });

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement(<<<'SQL'
CREATE VIEW client_payment_method_records AS
SELECT
    id,
    uuid,
    client_company_id,
    user_id,
    customer_profile_id,
    payment_profile_id,
    brand,
    last4,
    exp_month,
    exp_year,
    created_at,
    updated_at
FROM client_payment_methods
SQL);
        DB::statement(<<<'SQL'
CREATE VIEW client_payment_records AS
SELECT
    id,
    uuid,
    client_company_id,
    client_payment_method_id,
    user_id,
    amount,
    description,
    status,
    transaction_id,
    message,
    created_at,
    updated_at
FROM client_payments
SQL);
        DB::statement(<<<'SQL'
CREATE VIEW client_payment_listing AS
SELECT
    p.id,
    p.uuid,
    p.client_company_id,
    p.amount,
    p.description,
    p.status,
    p.transaction_id,
    p.message,
    p.created_at,
    u.name AS author_name,
    m.brand,
    m.last4
FROM client_payments p
LEFT JOIN users u ON u.id = p.user_id
LEFT JOIN client_payment_methods m ON m.id = p.client_payment_method_id
SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('DROP VIEW IF EXISTS client_payment_listing');
            DB::statement('DROP VIEW IF EXISTS client_payment_records');
            DB::statement('DROP VIEW IF EXISTS client_payment_method_records');
        }

        Schema::table('push_subscriptions', function (Blueprint $table): void {
            $table->string('public_key')->change();
            $table->string('auth_token')->change();
        });

        Schema::table('client_payment_methods', function (Blueprint $table): void {
            $table->string('customer_profile_id')->change();
            $table->string('payment_profile_id')->change();
        });

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('CREATE VIEW client_payment_method_records AS SELECT id, uuid, client_company_id, user_id, customer_profile_id, payment_profile_id, brand, last4, exp_month, exp_year, created_at, updated_at FROM client_payment_methods');
        DB::statement('CREATE VIEW client_payment_records AS SELECT id, uuid, client_company_id, client_payment_method_id, user_id, amount, description, status, transaction_id, message, created_at, updated_at FROM client_payments');
        DB::statement('CREATE VIEW client_payment_listing AS SELECT p.id, p.uuid, p.client_company_id, p.amount, p.description, p.status, p.transaction_id, p.message, p.created_at, u.name AS author_name, m.brand, m.last4 FROM client_payments p LEFT JOIN users u ON u.id = p.user_id LEFT JOIN client_payment_methods m ON m.id = p.client_payment_method_id');
    }
};
