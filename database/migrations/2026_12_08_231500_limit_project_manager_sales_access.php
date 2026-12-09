<?php

use App\Models\UserLevel;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Sales screens a project manager does not open. Projects stay available.
     *
     * @var list<string>
     */
    private array $denied = [
        'view-leads',
        'view-document-scanner',
        'view-quotations',
        'create-quotations',
        'update-quotations',
        'delete-quotations',
        'view-bids',
        'create-bids',
        'update-bids',
        'delete-bids',
        'view-bid-page',
        'view-bid-stages',
        'view-bid-revisions',
        'view-contract-signings',
        'view-contracts',
    ];

    public function up(): void
    {
        $level = UserLevel::query()->where('name', UserLevel::PROJECT_MANAGER)->first();

        if ($level === null) {
            return;
        }

        $level->forceFill([
            'permissions' => $this->deny($level->permissions),
            'mobile_permissions' => $this->deny($level->mobile_permissions),
        ])->save();
    }

    public function down(): void
    {
        $level = UserLevel::query()->where('name', UserLevel::PROJECT_MANAGER)->first();

        if ($level === null) {
            return;
        }

        $restore = [
            'view-bids',
            'update-bids',
            'view-bid-page',
            'view-bid-stages',
            'view-bid-revisions',
            'view-quotations',
            'update-quotations',
        ];

        $level->forceFill([
            'permissions' => $this->restore($level->permissions, $restore),
            'mobile_permissions' => $this->restore($level->mobile_permissions, $restore),
        ])->save();
    }

    /**
     * @param  array<string, bool>|null  $stored
     * @return array<string, bool>|null
     */
    private function deny(?array $stored): ?array
    {
        if (! is_array($stored)) {
            return $stored;
        }

        foreach ($this->denied as $permission) {
            $stored[$permission] = false;
        }

        return $stored;
    }

    /**
     * @param  array<string, bool>|null  $stored
     * @param  list<string>  $permissions
     * @return array<string, bool>|null
     */
    private function restore(?array $stored, array $permissions): ?array
    {
        if (! is_array($stored)) {
            return $stored;
        }

        foreach ($this->denied as $permission) {
            unset($stored[$permission]);
        }

        foreach ($permissions as $permission) {
            $stored[$permission] = true;
        }

        return $stored;
    }
};
