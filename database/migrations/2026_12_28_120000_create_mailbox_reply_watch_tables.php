<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Server: php artisan migrate --path=database/migrations/2026_12_28_120000_create_mailbox_reply_watch_tables.php --force
     */
    public function up(): void
    {
        Schema::create('mailbox_reply_watch_states', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('mailbox');
            $table->text('delta_token')->nullable();
            $table->string('last_message_id')->nullable();
            $table->timestamp('last_received_at')->nullable();
            $table->timestamp('last_polled_at')->nullable();
            $table->string('paused_reason')->nullable();
            $table->json('backlog')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'mailbox']);
        });

        Schema::create('mailbox_reply_watches', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('mailbox');
            $table->text('message_id');
            $table->char('message_key', 64);
            $table->string('conversation_id')->nullable();
            $table->string('status', 40);
            $table->unsignedBigInteger('template_id')->nullable();
            $table->json('proposed_template')->nullable();
            $table->json('card');
            $table->timestamp('snoozed_until')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->string('sent_message_id')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'mailbox', 'message_key']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mailbox_reply_watches');
        Schema::dropIfExists('mailbox_reply_watch_states');
    }
};
