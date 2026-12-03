<?php

use App\Models\User;
use App\Models\UserLevel;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $level = UserLevel::query()->where('name', UserLevel::SUPER_SALES_MANAGER)->first();

        if ($level === null) {
            return;
        }

        $permissions = $level->defaultPermissions();

        $level->forceFill([
            'permissions' => $permissions,
            'mobile_permissions' => $permissions,
        ])->save();

        User::query()
            ->where('level_id', $level->id)
            ->each(function (User $user): void {
                $user->forceFill([
                    'permission_overrides' => $this->withoutDenied($user->permission_overrides),
                    'mobile_permission_overrides' => $this->withoutDenied($user->mobile_permission_overrides),
                ])->save();
            });
    }

    public function down(): void
    {
        //
    }

    /**
     * @return array<string, bool>|null
     */
    private function withoutDenied(mixed $overrides): ?array
    {
        if (! is_array($overrides)) {
            return null;
        }

        foreach (UserLevel::SALES_MANAGER_DENIED as $permission) {
            unset($overrides[$permission]);
        }

        return $overrides === [] ? null : $overrides;
    }
};
