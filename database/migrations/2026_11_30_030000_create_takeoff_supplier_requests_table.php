<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('takeoff_supplier_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('takeoff_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained('contact_directory_contacts')->cascadeOnDelete();
            $table->string('subject');
            $table->text('body');
            $table->json('recipients');
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('mail_delivered')->default(false);
            $table->timestamps();

            $table->index(['takeoff_id', 'contact_id'], 'takeoff_supplier_request_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('takeoff_supplier_requests');
    }
};
