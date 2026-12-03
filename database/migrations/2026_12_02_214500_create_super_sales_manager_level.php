<?php

use App\Models\User;
use App\Models\UserLevel;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $level = UserLevel::query()->firstOrCreate([
            'name' => UserLevel::SUPER_SALES_MANAGER,
        ]);

        $level->forceFill([
            'permissions' => $level->defaultPermissions(),
            'mobile_permissions' => $level->defaultPermissions(),
        ])->save();

        User::query()
            ->whereRaw('LOWER(name) = ?', ['melissa'])
            ->where(function ($query): void {
                $query->whereRaw('LOWER(role) in (?, ?)', ['super_admin', 'super_administrator'])
                    ->orWhereHas('level', fn ($level) => $level->whereIn('name', UserLevel::SUPER_ADMIN_ALIASES));
            })
            ->each(function (User $user) use ($level): void {
                $user->forceFill([
                    'level_id' => $level->id,
                    'role' => 'super_sales_manager',
                ])->save();
            });
    }

    public function down(): void
    {
        $sales = UserLevel::query()->where('name', UserLevel::SUPER_SALES_MANAGER)->first();
        $super = UserLevel::query()->where('name', 'Super Administrator')->first()
            ?? UserLevel::query()->where('name', UserLevel::SUPER_ADMIN)->first();

        if ($sales && $super) {
            User::query()->where('level_id', $sales->id)->update([
                'level_id' => $super->id,
                'role' => 'super_administrator',
            ]);
        }

        $sales?->delete();
    }
};
