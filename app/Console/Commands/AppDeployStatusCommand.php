<?php

namespace App\Console\Commands;

use App\Support\AppDeployStatus;
use Illuminate\Console\Command;
use Symfony\Component\Process\Process;
use Throwable;

class AppDeployStatusCommand extends Command
{
    protected $signature = 'app:deploy-status {state : start or done}';

    protected $description = 'Mark a Forge deploy as started or finished for the system-updating banner';

    public function handle(): int
    {
        $state = strtolower(trim((string) $this->argument('state')));

        if ($state === 'start') {
            return $this->start();
        }

        if ($state === 'done') {
            return $this->done();
        }

        $this->error('Use start or done.');

        return self::FAILURE;
    }

    private function start(): int
    {
        $directory = dirname(AppDeployStatus::flagPath());

        if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
            $this->error('The deploy flag directory could not be created.');

            return self::FAILURE;
        }

        if (file_put_contents(AppDeployStatus::flagPath(), now()->utc()->toIso8601String()) === false) {
            $this->error('The deploy flag could not be written.');

            return self::FAILURE;
        }

        $this->info('Deploy marked as updating.');

        return self::SUCCESS;
    }

    private function done(): int
    {
        $flag = AppDeployStatus::flagPath();

        if (is_file($flag) && ! unlink($flag)) {
            $this->error('The deploy flag could not be removed.');

            return self::FAILURE;
        }

        $payload = json_encode([
            'version' => $this->freshVersion(),
            'updated_at' => now()->utc()->toIso8601String(),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if (! is_string($payload) || file_put_contents(AppDeployStatus::versionPath(), $payload."\n") === false) {
            $this->error('The app version file could not be written.');

            return self::FAILURE;
        }

        $this->info('Deploy marked as complete.');

        return self::SUCCESS;
    }

    private function freshVersion(): string
    {
        try {
            $process = new Process(['git', 'rev-parse', '--short', 'HEAD'], base_path());
            $process->setTimeout(5);
            $process->run();
            $hash = trim($process->getOutput());

            if ($process->isSuccessful() && preg_match('/^[0-9a-f]{4,40}$/i', $hash) === 1) {
                return $hash;
            }
        } catch (Throwable) {
            // Fall through to a timestamp when git is unavailable.
        }

        return now()->utc()->format('YmdHis');
    }
}
