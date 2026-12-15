<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('internal_messages', function (Blueprint $table): void {
            $table->unsignedBigInteger('reply_to_message_id')->nullable()->index();
        });

        Schema::create('internal_message_reactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('internal_message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('emoji', 16);
            $table->timestamps();

            $table->unique(['internal_message_id', 'user_id', 'emoji'], 'im_reaction_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('internal_message_reactions');

        Schema::table('internal_messages', function (Blueprint $table): void {
            $table->dropIndex(['reply_to_message_id']);
            $table->dropColumn('reply_to_message_id');
        });
    }
};
