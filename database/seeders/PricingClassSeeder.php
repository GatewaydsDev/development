<?php

namespace Database\Seeders;

use App\Models\PricingClass;
use Illuminate\Database\Seeder;

class PricingClassSeeder extends Seeder
{
    public function run(): void
    {
        foreach (PricingClass::DEFAULTS as $class) {
            PricingClass::query()->firstOrCreate(
                ['slug' => $class['slug']],
                ['name' => $class['name']],
            );
        }
    }
}
