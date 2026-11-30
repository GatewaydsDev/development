<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_quotations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('takeoff_id')->constrained()->cascadeOnDelete();
            $table->string('supplier_name');
            $table->string('quote_number')->nullable();
            $table->string('revision_label')->nullable();
            $table->date('quote_date')->nullable();
            $table->date('expires_at')->nullable();
            $table->string('storage_path')->nullable();
            $table->string('original_filename')->nullable();
            $table->text('included_scope')->nullable();
            $table->text('exclusions')->nullable();
            $table->text('pricing_notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('supplier_quotation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_quotation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->decimal('unit_price', 12, 2)->nullable();
            $table->text('notes')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['supplier_quotation_id', 'product_id'], 'supplier_quote_item_unique');
        });

        Schema::table('takeoff_opening_inclusions', function (Blueprint $table) {
            $table->foreignId('supplier_quotation_id')->nullable()->after('supplier_quote_id')->constrained('supplier_quotations')->nullOnDelete();
        });

        if (! Schema::hasTable('takeoff_supplier_quotes')) {
            return;
        }

        $map = [];

        foreach (DB::table('takeoff_supplier_quotes')->orderBy('id')->get() as $quote) {
            $map[$quote->id] = DB::table('supplier_quotations')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'takeoff_id' => $quote->takeoff_id,
                'supplier_name' => $quote->supplier_name,
                'quote_number' => $quote->quote_number,
                'revision_label' => $quote->revision_label,
                'quote_date' => $quote->quote_date,
                'expires_at' => $quote->expires_at,
                'storage_path' => $quote->storage_path,
                'original_filename' => $quote->original_filename,
                'included_scope' => $quote->included_scope,
                'exclusions' => $quote->exclusions,
                'pricing_notes' => $quote->pricing_notes,
                'created_by' => $quote->created_by,
                'created_at' => $quote->created_at,
                'updated_at' => $quote->updated_at,
            ]);
        }

        if (Schema::hasTable('takeoff_supplier_quote_items')) {
            foreach (DB::table('takeoff_supplier_quote_items')->orderBy('id')->get() as $item) {
                $quotationId = $map[$item->takeoff_supplier_quote_id] ?? null;

                if (! $quotationId) {
                    continue;
                }

                DB::table('supplier_quotation_items')->insert([
                    'supplier_quotation_id' => $quotationId,
                    'product_id' => $item->product_id,
                    'unit_price' => $item->unit_price,
                    'notes' => $item->notes,
                    'sort_order' => $item->sort_order,
                    'created_at' => $item->created_at,
                    'updated_at' => $item->updated_at,
                ]);
            }
        }

        foreach ($map as $oldId => $newId) {
            DB::table('takeoff_opening_inclusions')
                ->where('supplier_quote_id', $oldId)
                ->whereNull('supplier_quotation_id')
                ->update(['supplier_quotation_id' => $newId]);
        }
    }

    public function down(): void
    {
        Schema::table('takeoff_opening_inclusions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supplier_quotation_id');
        });

        Schema::dropIfExists('supplier_quotation_items');
        Schema::dropIfExists('supplier_quotations');
    }
};
