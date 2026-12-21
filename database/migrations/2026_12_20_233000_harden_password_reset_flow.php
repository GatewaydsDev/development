<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('password_reset_tokens') && ! Schema::hasColumn('password_reset_tokens', 'user_id')) {
            Schema::table('password_reset_tokens', function (Blueprint $table) {
                $table->unsignedBigInteger('user_id')->nullable()->index();
            });
        }

        if (! Schema::hasTable('password_histories')) {
            Schema::create('password_histories', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('password');
                $table->timestamp('created_at')->nullable();

                if (DB::getDriverName() !== 'sqlite') {
                    $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                }
            });
        }

        if (! Schema::hasTable('password_reset_challenges')) {
            Schema::create('password_reset_challenges', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('token_hash', 64)->index();
                $table->string('code_hash', 64);
                $table->timestamp('expires_at');
                $table->unsignedTinyInteger('attempts')->default(0);
                $table->timestamp('sent_at');
                $table->timestamp('consumed_at')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->timestamps();

                if (DB::getDriverName() !== 'sqlite') {
                    $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('password_reset_challenges');
        Schema::dropIfExists('password_histories');

        if (Schema::hasTable('password_reset_tokens') && Schema::hasColumn('password_reset_tokens', 'user_id')) {
            Schema::table('password_reset_tokens', function (Blueprint $table) {
                $table->dropColumn('user_id');
            });
        }
    }
};
