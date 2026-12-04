<?php

use App\Models\SamGovOpportunity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sam_gov_opportunities')) {
            return;
        }

        if (! Schema::hasColumn('sam_gov_opportunities', 'place_of_performance_street')) {
            Schema::table('sam_gov_opportunities', function (Blueprint $table): void {
                $table->string('place_of_performance_street')->nullable()->after('classification_code');
                $table->string('place_of_performance_street2')->nullable()->after('place_of_performance_street');
            });
        }

        DB::table('sam_gov_opportunities')
            ->whereNotNull('raw_data')
            ->whereNull('place_of_performance_street')
            ->orderBy('id')
            ->select(['id', 'raw_data'])
            ->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    $raw = json_decode((string) $row->raw_data, true);
                    $place = is_array($raw) ? ($raw['placeOfPerformance'] ?? null) : null;
                    [$street, $street2] = SamGovOpportunity::streetsFrom($place);

                    if ($street === null && $street2 === null) {
                        continue;
                    }

                    DB::table('sam_gov_opportunities')->where('id', $row->id)->update([
                        'place_of_performance_street' => $street,
                        'place_of_performance_street2' => $street2,
                    ]);
                }
            });
    }

    public function down(): void
    {
        if (! Schema::hasTable('sam_gov_opportunities')) {
            return;
        }

        Schema::table('sam_gov_opportunities', function (Blueprint $table): void {
            if (Schema::hasColumn('sam_gov_opportunities', 'place_of_performance_street2')) {
                $table->dropColumn('place_of_performance_street2');
            }

            if (Schema::hasColumn('sam_gov_opportunities', 'place_of_performance_street')) {
                $table->dropColumn('place_of_performance_street');
            }
        });
    }
};
