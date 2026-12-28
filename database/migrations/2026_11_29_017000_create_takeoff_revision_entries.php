<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('takeoff_revision_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('takeoff_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number')->default(1);
            $table->string('status', 40);
            $table->string('revised_by')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('notes')->nullable();
            $table->date('revised_on')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        $now = now();

        foreach (DB::table('takeoffs')->select('id', 'revision_number', 'status', 'created_by', 'updated_at')->orderBy('id')->get() as $takeoff) {
            $name = $takeoff->created_by
                ? DB::table('users')->where('id', $takeoff->created_by)->value('name')
                : null;
            $revisedOn = $takeoff->updated_at ? substr((string) $takeoff->updated_at, 0, 10) : null;

            DB::table('takeoff_revision_entries')->insert([
                'takeoff_id' => $takeoff->id,
                'number' => $takeoff->revision_number ?: 1,
                'status' => $takeoff->status ?: 'draft',
                'revised_by' => $name,
                'user_id' => $takeoff->created_by,
                'notes' => null,
                'revised_on' => $revisedOn,
                'sort_order' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('takeoff_revision_entries');
    }
};
