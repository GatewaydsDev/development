<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('door_thresholds', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('product_door_threshold', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('door_threshold_id')->constrained('door_thresholds')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['product_id', 'door_threshold_id'], 'product_threshold_unique');
        });

        $now = now();

        DB::table('door_thresholds')->insert([
            'uuid' => (string) Str::uuid(),
            'name' => '¼″ aluminum threshold',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('product_door_threshold');
        Schema::dropIfExists('door_thresholds');
    }
};
