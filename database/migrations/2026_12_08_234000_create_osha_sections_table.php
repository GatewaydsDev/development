<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('osha_sections', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('title');
            $table->string('osha_code')->nullable();
            $table->string('category')->nullable();
            $table->longText('content');
            $table->text('key_takeaways')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'category']);
        });

        Schema::create('osha_section_presentations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('osha_section_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('presented_on');
            $table->text('note')->nullable();
            $table->timestamps();

            $table->unique(
                ['osha_section_id', 'user_id', 'presented_on'],
                'osha_section_presentation_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('osha_section_presentations');
        Schema::dropIfExists('osha_sections');
    }
};
