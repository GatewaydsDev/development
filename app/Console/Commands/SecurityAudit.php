<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;

class SecurityAudit extends Command
{
    protected $signature = 'security:audit {--binary=}';

    protected $description = 'Run composer audit and record the result without stopping a deploy';

    public function handle(): int
    {
        $composer = $this->composerBinary();

        if ($composer === null) {
            Log::warning('composer audit was skipped because the composer binary was not found.');
            $this->warn('composer was not found. Audit skipped.');

            return self::SUCCESS;
        }

        $process = new Process(
            [$composer, 'audit', '--locked', '--abandoned=report', '--no-interaction'],
            base_path(),
        );
        $process->setTimeout(120);
        $process->run();
        $output = trim($process->getOutput()."\n".$process->getErrorOutput());

        if ($process->isSuccessful()) {
            Log::info('composer audit completed.', ['output' => $output]);
            $this->info($output === '' ? 'composer audit found no advisories.' : $output);

            return self::SUCCESS;
        }

        Log::warning('composer audit reported advisories.', [
            'exit' => $process->getExitCode(),
            'output' => $output,
        ]);
        $this->warn($output === '' ? 'composer audit reported advisories.' : $output);

        return self::SUCCESS;
    }

    private function composerBinary(): ?string
    {
        $binary = $this->option('binary');

        if (is_string($binary) && $binary !== '') {
            return is_executable($binary) ? $binary : null;
        }

        $found = null;

        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $directory) {
            $path = $directory.DIRECTORY_SEPARATOR.'composer';

            if (is_executable($path)) {
                $found = $path;
                break;
            }
        }

        return $found;
    }
}
