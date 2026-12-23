<?php

use App\Support\LeadProcedure;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Server: php artisan migrate --path=database/migrations/2026_12_22_160000_create_lead_view_and_procedure.php --force
     *
     * Lead listing and form views with JSON one-to-many fields, plus sp_manage_lead
     * for insert (pType 1), update (pType 2), and delete (pType 3).
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql' || ! Schema::hasTable('leads')) {
            return;
        }

        LeadProcedure::install();
    }

    public function down(): void
    {
        LeadProcedure::remove();
    }
};
