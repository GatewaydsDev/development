<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('takeoff_openings', function (Blueprint $table) {
            $table->string('door_panel')->nullable()->after('finish');
            $table->string('door_hinge')->nullable()->after('door_panel');
            $table->string('sound_seal')->nullable()->after('door_hinge');
            $table->string('vision_light')->nullable()->after('sound_seal');
            $table->string('door_threshold')->nullable()->after('vision_light');
        });
    }

    public function down(): void
    {
        Schema::table('takeoff_openings', function (Blueprint $table) {
            $table->dropColumn(['door_panel', 'door_hinge', 'sound_seal', 'vision_light', 'door_threshold']);
        });
    }
};
