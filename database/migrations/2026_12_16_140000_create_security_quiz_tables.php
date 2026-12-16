<?php

use Database\Seeders\SecurityQuizSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('security_quiz_questions', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 80)->unique();
            $table->string('topic', 32);
            $table->text('prompt');
            $table->text('explanation');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['topic', 'is_active']);
        });

        Schema::create('security_quiz_choices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('security_quiz_question_id')->constrained()->cascadeOnDelete();
            $table->string('code', 40);
            $table->text('label');
            $table->boolean('is_correct')->default(false);
            $table->unsignedTinyInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['security_quiz_question_id', 'code'], 'security_quiz_choice_code_unique');
        });

        Schema::create('security_quiz_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('quiz_on');
            $table->string('source', 16)->default('daily');
            $table->string('status', 16)->default('pending');
            $table->json('presented');
            $table->unsignedSmallInteger('question_count')->default(0);
            $table->unsignedSmallInteger('correct_count')->nullable();
            $table->unsignedTinyInteger('score_percent')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'quiz_on', 'source'], 'security_quiz_attempt_day_unique');
            $table->index(['user_id', 'status']);
        });

        Schema::create('security_quiz_responses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('security_quiz_attempt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('security_quiz_question_id')->constrained()->cascadeOnDelete();
            $table->foreignId('security_quiz_choice_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_correct');
            $table->timestamp('answered_at');
            $table->timestamps();

            $table->unique(['security_quiz_attempt_id', 'security_quiz_question_id'], 'security_quiz_response_once');
        });

        Schema::create('security_quiz_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 32)->default('in_training');
            $table->timestamp('qualified_at')->nullable();
            $table->timestamp('reset_at')->nullable();
            $table->timestamps();

            $table->unique('user_id');
            $table->index('status');
        });

        (new SecurityQuizSeeder)->run();
    }

    public function down(): void
    {
        Schema::dropIfExists('security_quiz_profiles');
        Schema::dropIfExists('security_quiz_responses');
        Schema::dropIfExists('security_quiz_attempts');
        Schema::dropIfExists('security_quiz_choices');
        Schema::dropIfExists('security_quiz_questions');
    }
};
