<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_quotation_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_quotation_id')->constrained()->cascadeOnDelete();
            $table->string('label');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['supplier_quotation_id', 'label'], 'supplier_quote_revision_unique');
        });

        if (! Schema::hasTable('supplier_quotations')) {
            return;
        }

        $now = now();

        foreach (DB::table('supplier_quotations')->orderBy('id')->get(['id', 'revision_label']) as $quotation) {
            $label = trim((string) $quotation->revision_label);

            if ($label === '') {
                continue;
            }

            DB::table('supplier_quotation_revisions')->insert([
                'supplier_quotation_id' => $quotation->id,
                'label' => $label,
                'sort_order' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_quotation_revisions');
    }
};
