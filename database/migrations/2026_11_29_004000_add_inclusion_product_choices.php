<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('takeoff_opening_inclusions', function (Blueprint $table) {
            $table->foreignId('door_configuration_id')->nullable()->after('product_id')->constrained('door_configurations')->nullOnDelete();
            $table->string('handing')->nullable()->after('door_configuration_id');
            $table->string('frame_type')->nullable()->after('handing');
            $table->string('door_panel')->nullable()->after('frame_type');
            $table->string('finish')->nullable()->after('door_panel');
            $table->string('door_hinge')->nullable()->after('finish');
            $table->string('sound_seal')->nullable()->after('door_hinge');
            $table->string('vision_light')->nullable()->after('sound_seal');
            $table->string('door_threshold')->nullable()->after('vision_light');
        });
    }

    public function down(): void
    {
        Schema::table('takeoff_opening_inclusions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('door_configuration_id');
            $table->dropColumn(['handing', 'frame_type', 'door_panel', 'finish', 'door_hinge', 'sound_seal', 'vision_light', 'door_threshold']);
        });
    }
};
