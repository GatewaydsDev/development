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
        Schema::create('door_hinges', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('product_door_hinge', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('door_hinge_id')->constrained('door_hinges')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['product_id', 'door_hinge_id']);
        });

        $now = now();

        foreach ([
            'Standard hinge, up to STC 45',
            'Electrified hinge',
        ] as $name) {
            DB::table('door_hinges')->insert([
                'uuid' => (string) Str::uuid(),
                'name' => $name,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_door_hinge');
        Schema::dropIfExists('door_hinges');
    }
};
