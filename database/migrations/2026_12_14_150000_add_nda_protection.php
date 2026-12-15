<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['companies', 'contact_companies', 'projects', 'takeoffs'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->boolean('is_nda')->default(false);
                $table->date('nda_signed_at')->nullable();
                $table->date('nda_expires_at')->nullable();
                $table->text('nda_notes')->nullable();
            });
        }

        Schema::create('nda_access_users', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('ndable_type', 191);
            $table->unsignedBigInteger('ndable_id');
            $table->timestamps();

            $table->unique(['user_id', 'ndable_type', 'ndable_id'], 'nda_access_users_unique');
            $table->index(['ndable_type', 'ndable_id'], 'nda_access_users_record_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nda_access_users');

        foreach (['companies', 'contact_companies', 'projects', 'takeoffs'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->dropColumn(['is_nda', 'nda_signed_at', 'nda_expires_at', 'nda_notes']);
            });
        }
    }
};
