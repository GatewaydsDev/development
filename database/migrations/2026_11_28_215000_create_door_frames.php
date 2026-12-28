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
        Schema::create('door_frames', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('product_door_frame', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('door_frame_id')->constrained('door_frames')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['product_id', 'door_frame_id']);
        });

        $now = now();

        foreach ([
            'Slip-in with trim',
            'Z anchor',
            'Nailing straps',
            'T anchor',
            'Punch & dimple',
        ] as $name) {
            DB::table('door_frames')->insert([
                'uuid' => (string) Str::uuid(),
                'name' => $name,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_door_frame');
        Schema::dropIfExists('door_frames');
    }
};
