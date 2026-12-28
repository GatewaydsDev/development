<?php

use App\Models\UserLevel;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $this->grant(UserLevel::ADMINISTRATOR, view: true, manage: true);
        $this->grant(UserLevel::ADMIN, view: true, manage: true);
        $this->grant(UserLevel::PROJECT_MANAGER, view: true, manage: true);
        $this->grant(UserLevel::FOREMAN, view: true, manage: false);
    }

    public function down(): void
    {
        foreach ([
            UserLevel::ADMINISTRATOR,
            UserLevel::ADMIN,
            UserLevel::PROJECT_MANAGER,
            UserLevel::FOREMAN,
        ] as $name) {
            $level = UserLevel::query()->where('name', $name)->first();

            if ($level === null) {
                continue;
            }

            $level->forceFill([
                'permissions' => $this->forget($level->permissions),
                'mobile_permissions' => $this->forget($level->mobile_permissions),
            ])->save();
        }
    }

    private function grant(string $name, bool $view, bool $manage): void
    {
        $level = UserLevel::query()->where('name', $name)->first();

        if ($level === null || ! is_array($level->permissions)) {
            return;
        }

        $level->forceFill([
            'permissions' => $this->set($level->permissions, $view, $manage),
            'mobile_permissions' => is_array($level->mobile_permissions)
                ? $this->set($level->mobile_permissions, $view, $manage)
                : $level->mobile_permissions,
        ])->save();
    }

    /**
     * @param  array<string, bool>  $stored
     * @return array<string, bool>
     */
    private function set(array $stored, bool $view, bool $manage): array
    {
        $stored['view-osha-sections'] = $view;
        $stored['manage-osha-sections'] = $manage;

        return $stored;
    }

    /**
     * @param  array<string, bool>|null  $stored
     * @return array<string, bool>|null
     */
    private function forget(?array $stored): ?array
    {
        if (! is_array($stored)) {
            return $stored;
        }

        unset($stored['view-osha-sections'], $stored['manage-osha-sections']);

        return $stored;
    }
};
