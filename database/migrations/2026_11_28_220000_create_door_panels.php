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
        Schema::create('door_panels', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('product_door_panel', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('door_panel_id')->constrained('door_panels')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['product_id', 'door_panel_id']);
        });

        $now = now();

        foreach ([
            '1¾″ thick panel',
            'Seamless edge on top and sides',
            'Adjustable door bottom',
            'ADA-compliant for push/pull maximum force',
        ] as $name) {
            DB::table('door_panels')->insert([
                'uuid' => (string) Str::uuid(),
                'name' => $name,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_door_panel');
        Schema::dropIfExists('door_panels');
    }
};
