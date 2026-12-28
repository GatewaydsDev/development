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
        Schema::create('door_sound_seals', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('product_door_sound_seal', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('door_sound_seal_id')->constrained('door_sound_seals')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['product_id', 'door_sound_seal_id'], 'product_sound_seal_unique');
        });

        $now = now();

        foreach ([
            'NC3 perimeter seal',
            'NC2 door bottom seal',
        ] as $name) {
            DB::table('door_sound_seals')->insert([
                'uuid' => (string) Str::uuid(),
                'name' => $name,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_door_sound_seal');
        Schema::dropIfExists('door_sound_seals');
    }
};
