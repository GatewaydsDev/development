<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_quotation_sends', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_quotation_id')->constrained('supplier_quotations')->cascadeOnDelete();
            $table->foreignId('sent_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('from_mailbox')->nullable();
            $table->string('recipient_email');
            $table->string('subject')->nullable();
            $table->timestamp('sent_at');
            $table->timestamps();

            $table->index(['supplier_quotation_id', 'sent_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_quotation_sends');
    }
};
