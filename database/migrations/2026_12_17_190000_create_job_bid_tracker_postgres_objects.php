<?php

use App\Support\JobBidTrackerProcedure;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        JobBidTrackerProcedure::install();
    }

    public function down(): void
    {
        JobBidTrackerProcedure::remove();
    }
};
