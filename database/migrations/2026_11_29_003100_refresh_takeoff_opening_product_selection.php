<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $view = DB::select("SHOW FULL TABLES WHERE Tables_in_".DB::getDatabaseName()." = 'takeoff_opening_form' AND Table_type = 'VIEW'");

        if ($view === []) {
            return;
        }

        DB::statement('RENAME TABLE takeoff_opening_form TO takeoff_opening_form_previous');
        DB::statement(<<<'SQL'
CREATE VIEW takeoff_opening_form AS
SELECT
    base.*,
    openings.building_name,
    CAST(openings.frame_width AS CHAR) AS frame_width,
    CAST(openings.frame_height AS CHAR) AS frame_height,
    CAST(openings.frame_depth AS CHAR) AS frame_depth,
    openings.door_panel,
    openings.door_hinge,
    openings.sound_seal,
    openings.vision_light,
    openings.door_threshold
FROM takeoff_opening_form_previous AS base
INNER JOIN takeoff_openings AS openings ON openings.id = base.id
SQL);
        DB::statement('DROP VIEW takeoff_opening_form_previous');
    }

    public function down(): void
    {
        // The expanded view still reads columns that remain on takeoff_openings.
    }
};
