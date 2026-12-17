<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedBigInteger('contact_company_id')->nullable()->after('company_name');
            $table->index('contact_company_id');
        });

        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->foreign('contact_company_id')
                ->references('id')
                ->on('contact_companies')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (DB::getDriverName() !== 'sqlite') {
                $table->dropForeign(['contact_company_id']);
            }

            $table->dropIndex(['contact_company_id']);
            $table->dropColumn('contact_company_id');
        });
    }
};
