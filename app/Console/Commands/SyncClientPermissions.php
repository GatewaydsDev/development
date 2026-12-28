<?php

namespace App\Console\Commands;

use App\Support\UserLevelCatalog;
use Illuminate\Console\Command;

class SyncClientPermissions extends Command
{
    protected $signature = 'access:sync-client-permissions';

    protected $description = 'Write the baseline website and mobile gates for the Client user-level hierarchy.';

    public function handle(): int
    {
        UserLevelCatalog::seed();
        UserLevelCatalog::syncClientPermissions();
        $this->info('Client portal permissions are synced for website and mobile.');

        return self::SUCCESS;
    }
}
