<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users') || Schema::hasColumn('users', 'employee_id')) {
            return;
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedBigInteger('employee_id')->nullable()->after('level_id');
            $table->unique('employee_id');
        });

        if (Schema::hasTable('employees') && Schema::hasColumn('employees', 'user_id')) {
            foreach (DB::table('employees')->whereNotNull('user_id')->orderBy('id')->get(['id', 'user_id']) as $employee) {
                DB::table('users')
                    ->where('id', $employee->user_id)
                    ->whereNull('employee_id')
                    ->update(['employee_id' => $employee->id]);
            }
        }

        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->foreign('employee_id')
                ->references('id')
                ->on('employees')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('users') || ! Schema::hasColumn('users', 'employee_id')) {
            return;
        }

        Schema::table('users', function (Blueprint $table): void {
            if (DB::getDriverName() !== 'sqlite') {
                $table->dropForeign(['employee_id']);
            }

            $table->dropUnique(['employee_id']);
            $table->dropColumn('employee_id');
        });
    }
};
