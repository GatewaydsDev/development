<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('takeoff_extracted_items', function (Blueprint $table) {
            $table->string('frame_profile')->nullable()->after('frame_material');
            $table->string('active_leaf_width')->nullable()->after('inactive_leaf');
            $table->string('inactive_leaf_width')->nullable()->after('active_leaf_width');
            $table->string('opening_width')->nullable()->after('inactive_leaf_width');
            $table->string('head_detail')->nullable()->after('thickness');
            $table->string('jamb_detail')->nullable()->after('head_detail');
            $table->string('manufacturer')->nullable()->after('specification_section');
            $table->string('assembly')->nullable()->after('specialty');
            $table->unsignedTinyInteger('leaf_count')->nullable()->after('assembly');
            $table->unsignedInteger('schedule_row')->nullable()->after('page_number');
            $table->boolean('width_discrepancy')->default(false)->after('leaf_count');
            $table->json('missing_fields')->nullable()->after('width_discrepancy');
        });

        Schema::table('takeoff_analysis_runs', function (Blueprint $table) {
            $table->json('summary')->nullable()->after('error');
            $table->timestamp('verified_at')->nullable()->after('summary');
            $table->foreignId('verified_by')->nullable()->after('verified_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('takeoff_analysis_runs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('verified_by');
            $table->dropColumn(['summary', 'verified_at']);
        });

        Schema::table('takeoff_extracted_items', function (Blueprint $table) {
            $table->dropColumn([
                'frame_profile',
                'active_leaf_width',
                'inactive_leaf_width',
                'opening_width',
                'head_detail',
                'jamb_detail',
                'manufacturer',
                'assembly',
                'leaf_count',
                'schedule_row',
                'width_discrepancy',
                'missing_fields',
            ]);
        });
    }
};
