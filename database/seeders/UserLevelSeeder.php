<?php

namespace Database\Seeders;

use App\Models\UserLevel;
use Illuminate\Database\Seeder;

class UserLevelSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        collect([
            'Super Admin',
            'Super Sales Manager',
            'Administrator',
            'Admin',
            'Foreman',
            'Employee',
            'Project Manager',
            'User',
            'Visitor',
            'Client',
            'Client View',
            'Client Manager',
            'Client Administrator',
        ])->each(function (string $name): void {
            $level = UserLevel::firstOrCreate([
                'name' => $name,
            ]);

            if ($level->permissions === null || in_array($level->name, [UserLevel::ADMINISTRATOR, UserLevel::SUPER_SALES_MANAGER], true)) {
                $level->forceFill([
                    'permissions' => $level->defaultPermissions(),
                ])->save();
            }
        });
    }
}
