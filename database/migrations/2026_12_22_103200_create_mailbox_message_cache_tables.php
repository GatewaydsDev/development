<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cached mailbox headers and bodies for Outlook-style reading.
 *
 * Rollback: php artisan migrate:rollback --step=1
 * drops mailbox_sync_states, email_sync_staging, and mailbox_messages.
 * Graph mail itself is unchanged. After rollback the Email page reads
 * Microsoft 365 on every list and message open again.
 *
 * Rate limits: Graph 429 responses keep the last cached list/body and
 * honor Retry-After. Refresh again after the backoff window.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mailbox_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('mailbox');
            $table->string('folder', 32);
            $table->char('message_key', 64);
            $table->text('message_id');
            $table->string('conversation_id')->nullable();
            $table->string('from_name')->nullable();
            $table->string('from_email')->nullable();
            $table->string('sender')->nullable();
            $table->string('subject')->nullable();
            $table->text('preview')->nullable();
            $table->json('recipients')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->boolean('is_read')->default(false);
            $table->boolean('has_attachments')->default(false);
            $table->longText('body_text')->nullable();
            $table->longText('body_html')->nullable();
            $table->json('attachments')->nullable();
            $table->json('images')->nullable();
            $table->timestamp('body_fetched_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'mailbox', 'message_key']);
            $table->index(['mailbox', 'is_read']);
        });

        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            DB::statement('CREATE INDEX mailbox_messages_mailbox_folder_received_idx ON mailbox_messages (mailbox, folder, received_at DESC)');
        } else {
            Schema::table('mailbox_messages', function (Blueprint $table) {
                $table->index(['mailbox', 'folder', 'received_at'], 'mailbox_messages_mailbox_folder_received_idx');
            });
        }

        Schema::create('email_sync_staging', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('mailbox');
            $table->string('folder', 32);
            $table->text('message_id');
            $table->char('message_key', 64);
            $table->text('delta_token')->nullable();
            $table->uuid('batch_id');
            $table->json('payload');
            $table->timestamps();

            $table->index(['user_id', 'mailbox', 'batch_id']);
            $table->unique(['user_id', 'mailbox', 'message_key', 'batch_id']);
        });

        Schema::create('mailbox_sync_states', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('mailbox');
            $table->string('folder', 32);
            $table->text('delta_token')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'mailbox', 'folder']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mailbox_sync_states');
        Schema::dropIfExists('email_sync_staging');
        Schema::dropIfExists('mailbox_messages');
    }
};
