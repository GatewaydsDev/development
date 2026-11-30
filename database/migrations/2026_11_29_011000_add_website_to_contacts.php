<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_directory_contacts', function (Blueprint $table) {
            $table->string('website')->nullable()->after('supplier_name');
        });
    }

    public function down(): void
    {
        Schema::table('contact_directory_contacts', function (Blueprint $table) {
            $table->dropColumn('website');
        });
    }
};
