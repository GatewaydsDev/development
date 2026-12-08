<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_payment_methods', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('client_company_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('customer_profile_id');
            $table->string('payment_profile_id');
            $table->string('brand', 32)->nullable();
            $table->string('last4', 4)->nullable();
            $table->unsignedTinyInteger('exp_month')->nullable();
            $table->unsignedSmallInteger('exp_year')->nullable();
            $table->timestamps();
        });

        Schema::create('client_payments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('client_company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_payment_method_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('description');
            $table->string('status', 16);
            $table->string('transaction_id')->nullable();
            $table->string('message')->nullable();
            $table->timestamps();

            $table->index(['client_company_id', 'created_at']);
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

        Schema::dropIfExists('client_payments');
        Schema::dropIfExists('client_payment_methods');
    }

    /**
     * Record views are one table, so MySQL can insert, update, and delete through them.
     * The listing view joins the payer and the saved card and is read-only.
     *
     * @return array<string, string>
     */
    private function views(): array
    {
        return [
            'client_payment_method_records' => <<<'SQL'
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
SQL,
            'client_payment_records' => <<<'SQL'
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
SQL,
            'client_payment_listing' => <<<'SQL'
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
SQL,
        ];
    }
};
