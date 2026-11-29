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
        Schema::create('door_finishes', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('product_door_finish', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('door_finish_id')->constrained('door_finishes')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['product_id', 'door_finish_id']);
        });

        $now = now();

        foreach ([
            'Wood Veneer Available',
            'Moldings & More',
            'Historic Designs',
            'Stainless Steel',
            'Prime Painted',
        ] as $name) {
            DB::table('door_finishes')->insert([
                'uuid' => (string) Str::uuid(),
                'name' => $name,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_door_finish');
        Schema::dropIfExists('door_finishes');
    }
};
