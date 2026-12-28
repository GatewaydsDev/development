<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('product_cam_lift_hinges')) {
            Schema::create('product_cam_lift_hinges', function (Blueprint $table): void {
                $table->id();
                $table->string('name')->unique();
            });
        }

        if (! Schema::hasColumn('products', 'cam_lift_hinge_id')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->foreignId('cam_lift_hinge_id')
                    ->nullable()
                    ->after('sci_standard_id')
                    ->constrained('product_cam_lift_hinges')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('products', 'cam_lift_hinge_id')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('cam_lift_hinge_id');
            });
        }

        Schema::dropIfExists('product_cam_lift_hinges');
    }
};
