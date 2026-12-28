<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('two_factor_phone')->nullable()->after('email');
            $table->timestamp('phone_verified_at')->nullable()->after('two_factor_phone');
            $table->boolean('two_factor_enabled')->default(false)->after('phone_verified_at');
            $table->string('two_factor_channel', 16)->nullable()->after('two_factor_enabled');
        });

        Schema::create('two_factor_challenges', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 16);
            $table->string('code_hash', 64);
            $table->timestamp('expires_at');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('sent_at');
            $table->timestamp('consumed_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('two_factor_challenges');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'two_factor_phone',
                'phone_verified_at',
                'two_factor_enabled',
                'two_factor_channel',
            ]);
        });
    }
};
