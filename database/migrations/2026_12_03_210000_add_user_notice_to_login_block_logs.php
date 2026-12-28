<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('login_block_logs', function (Blueprint $table) {
            $table->timestamp('user_notified_at')->nullable()->after('emails_sent');
            $table->string('user_notified_email')->nullable()->after('user_notified_at');
        });
    }

    public function down(): void
    {
        Schema::table('login_block_logs', function (Blueprint $table) {
            $table->dropColumn(['user_notified_at', 'user_notified_email']);
        });
    }
};
