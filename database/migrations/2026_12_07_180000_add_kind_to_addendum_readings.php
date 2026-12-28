<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('addendum_readings', function (Blueprint $table) {
            $table->string('kind', 16)->default('addendum')->after('user_id');
            $table->index('kind');
        });
    }

    public function down(): void
    {
        Schema::table('addendum_readings', function (Blueprint $table) {
            $table->dropIndex(['kind']);
            $table->dropColumn('kind');
        });
    }
};
