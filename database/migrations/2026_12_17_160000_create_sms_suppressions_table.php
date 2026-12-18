<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_suppressions', function (Blueprint $table): void {
            $table->id();
            $table->string('phone_hash', 64)->unique();
            $table->string('phone_mask', 20);
            $table->string('reason', 40);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_suppressions');
    }
};
