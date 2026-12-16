<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assistant_searches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('phrase', 160);
            $table->string('normalized', 160);
            $table->timestamp('last_used_at');
            $table->timestamps();

            $table->unique(['user_id', 'normalized']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_searches');
    }
};
