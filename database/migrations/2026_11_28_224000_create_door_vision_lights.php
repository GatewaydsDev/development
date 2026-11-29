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
        Schema::create('door_vision_lights', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('product_door_vision_light', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('door_vision_light_id')->constrained('door_vision_lights')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['product_id', 'door_vision_light_id'], 'product_vision_light_unique');
        });

        $now = now();

        foreach ([
            'Vision lights',
            'Side lights',
            'Transoms',
        ] as $name) {
            DB::table('door_vision_lights')->insert([
                'uuid' => (string) Str::uuid(),
                'name' => $name,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_door_vision_light');
        Schema::dropIfExists('door_vision_lights');
    }
};
