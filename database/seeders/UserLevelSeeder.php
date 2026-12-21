<?php

namespace Database\Seeders;

use App\Models\UserLevel;
use App\Support\UserLevelCatalog;
use Illuminate\Database\Seeder;

class UserLevelSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        UserLevelCatalog::seed();

        foreach (UserLevelCatalog::definitions() as $definition) {
            $level = UserLevel::firstOrCreate([
                'name' => $definition['name'],
            ]);

            $level->forceFill([
                'scope' => $definition['scope'],
                'sort_order' => $definition['sort_order'],
            ]);

            if ($level->permissions === null) {
                $level->forceFill([
                    'permissions' => $level->defaultPermissions(),
                ]);
            }

            $level->save();
        }

        UserLevelCatalog::syncClientPermissions();
    }
}
