<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class PruneTemporaryFiles extends Command
{
    protected $signature = 'security:prune-temporary-files {--hours=24}';

    protected $description = 'Delete leftover temporary files that are older than a day';

    public function handle(): int
    {
        $seconds = max(1, (int) $this->option('hours')) * 3600;
        $cutoff = time() - $seconds;
        $root = sys_get_temp_dir();
        $removed = 0;
        $names = scandir($root) ?: [];

        foreach ($names as $name) {
            if ($name === '.' || $name === '..' || ! $this->temporary($name)) {
                continue;
            }

            $path = $root.DIRECTORY_SEPARATOR.$name;

            if (filemtime($path) === false || filemtime($path) > $cutoff) {
                continue;
            }

            $removed += $this->delete($path);
        }

        $this->info("Removed {$removed} temporary files.");

        return self::SUCCESS;
    }

    private function temporary(string $name): bool
    {
        foreach ([
            'gateway-ocr-',
            'bid-directory-',
            'bid-document-',
            'bidhtml',
            'project-document-',
            'project-directory-',
            'gds-control-',
            'gds-quote-',
            'gds-logo-',
            'gds-sign-',
            'product-catalog-',
            'receipt',
        ] as $prefix) {
            if (str_starts_with($name, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function delete(string $path): int
    {
        if (is_file($path) || is_link($path)) {
            return @unlink($path) ? 1 : 0;
        }

        if (! is_dir($path)) {
            return 0;
        }

        $removed = 0;

        foreach (scandir($path) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }

            $removed += $this->delete($path.DIRECTORY_SEPARATOR.$name);
        }

        @rmdir($path);

        return $removed;
    }
}
