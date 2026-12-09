<?php

use App\Models\UserLevel;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Field work a project manager runs across every crew, plus updates sent to the client company.
     *
     * @var list<string>
     */
    private array $grants = [
        'view-employees',
        'create-employees',
        'update-employees',
        'delete-employees',
        'view-work-schedule',
        'view-job-progress',
        'send-quality-control-reports',
        'view-daily-tasks',
        'manage-daily-tasks',
        'view-attendance',
    ];

    public function up(): void
    {
        $level = UserLevel::query()->firstOrCreate(['name' => UserLevel::PROJECT_MANAGER]);

        $level->forceFill([
            'permissions' => $this->grant($level->permissions, $level->defaultPermissions()),
            'mobile_permissions' => is_array($level->mobile_permissions)
                ? $this->grant($level->mobile_permissions, $level->mobile_permissions)
                : $level->mobile_permissions,
        ])->save();
    }

    public function down(): void
    {
        $level = UserLevel::query()->where('name', UserLevel::PROJECT_MANAGER)->first();

        if ($level === null) {
            return;
        }

        $level->forceFill([
            'permissions' => $this->revoke($level->permissions),
            'mobile_permissions' => $this->revoke($level->mobile_permissions),
        ])->save();
    }

    /**
     * @param  array<string, bool>|null  $stored
     * @param  array<string, bool>  $base
     * @return array<string, bool>
     */
    private function grant(?array $stored, array $base): array
    {
        $permissions = is_array($stored) ? $stored : $base;

        foreach ($this->grants as $permission) {
            $permissions[$permission] = true;
        }

        return $permissions;
    }

    /**
     * @param  array<string, bool>|null  $stored
     * @return array<string, bool>|null
     */
    private function revoke(?array $stored): ?array
    {
        if (! is_array($stored)) {
            return $stored;
        }

        foreach ($this->grants as $permission) {
            $stored[$permission] = false;
        }

        return $stored;
    }
};
