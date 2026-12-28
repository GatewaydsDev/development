<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_directory_contacts', function (Blueprint $table) {
            $table->foreignId('manufacturer_id')
                ->nullable()
                ->after('company_id')
                ->constrained('manufacturers')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('contact_directory_contacts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('manufacturer_id');
        });
    }
};
