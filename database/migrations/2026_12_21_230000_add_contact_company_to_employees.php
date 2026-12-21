<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('employees') && ! Schema::hasColumn('employees', 'contact_company_id')) {
            Schema::table('employees', function (Blueprint $table): void {
                $table->unsignedBigInteger('contact_company_id')->nullable()->after('user_id');
                $table->index('contact_company_id');
            });

            if (DB::getDriverName() !== 'sqlite' && Schema::hasTable('contact_companies')) {
                Schema::table('employees', function (Blueprint $table): void {
                    $table->foreign('contact_company_id')
                        ->references('id')
                        ->on('contact_companies')
                        ->nullOnDelete();
                });
            }
        }

        if (! Schema::hasTable('employees') || ! Schema::hasColumn('employees', 'contact_company_id')) {
            return;
        }

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'contact_company_id')) {
            $links = DB::table('users')
                ->whereNotNull('contact_company_id')
                ->where(function ($query): void {
                    $query->whereNotNull('employee_id');

                    if (Schema::hasColumn('employees', 'user_id')) {
                        $query->orWhereIn('id', DB::table('employees')->whereNotNull('user_id')->select('user_id'));
                    }
                })
                ->get(['id', 'employee_id', 'contact_company_id']);

            foreach ($links as $user) {
                if ($user->employee_id) {
                    DB::table('employees')
                        ->where('id', $user->employee_id)
                        ->whereNull('contact_company_id')
                        ->update(['contact_company_id' => $user->contact_company_id]);
                }

                if (Schema::hasColumn('employees', 'user_id')) {
                    DB::table('employees')
                        ->where('user_id', $user->id)
                        ->whereNull('contact_company_id')
                        ->update(['contact_company_id' => $user->contact_company_id]);
                }
            }
        }

        $parentId = $this->parentContactCompanyId();

        if ($parentId) {
            DB::table('employees')
                ->whereNull('contact_company_id')
                ->update(['contact_company_id' => $parentId]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('employees') || ! Schema::hasColumn('employees', 'contact_company_id')) {
            return;
        }

        Schema::table('employees', function (Blueprint $table): void {
            if (DB::getDriverName() !== 'sqlite') {
                $table->dropForeign(['contact_company_id']);
            }

            $table->dropIndex(['contact_company_id']);
            $table->dropColumn('contact_company_id');
        });
    }

    private function parentContactCompanyId(): ?int
    {
        if (! Schema::hasTable('contact_companies')) {
            return null;
        }

        $name = 'Gateway Door Systems';

        if (Schema::hasTable('companies')) {
            $company = DB::table('companies')->orderByDesc('id')->first();
            $name = trim((string) (($company->legal_name ?? null) ?: ($company->name ?? $name)));
        }

        $existing = DB::table('contact_companies')
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->value('id');

        if ($existing) {
            return (int) $existing;
        }

        if (Schema::hasColumn('contact_companies', 'company_type')) {
            $parent = DB::table('contact_companies')->where('company_type', 'parent')->value('id');

            return $parent ? (int) $parent : null;
        }

        return null;
    }
};
