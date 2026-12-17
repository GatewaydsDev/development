<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;

class SecurityAudit extends Command
{
    protected $signature = 'security:audit {--binary=}';

    protected $description = 'Run composer and npm audits and record the result without stopping a deploy';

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
        } else {
            Log::warning('composer audit reported advisories.', [
                'exit' => $process->getExitCode(),
                'output' => $output,
            ]);
            $this->warn($output === '' ? 'composer audit reported advisories.' : $output);
        }

        $this->auditNpm();

        return self::SUCCESS;
    }

    private function auditNpm(): void
    {
        $npm = $this->executable('npm');

        if ($npm === null) {
            Log::warning('npm audit was skipped because the npm binary was not found.');
            $this->warn('npm was not found. Audit skipped.');

            return;
        }

        $process = new Process([$npm, 'audit', '--json'], base_path());
        $process->setTimeout(120);
        $process->run();
        $output = trim($process->getOutput()."\n".$process->getErrorOutput());

        if ($process->isSuccessful()) {
            Log::info('npm audit completed.', ['output' => $output]);
            $this->info('npm audit found no advisories.');

            return;
        }

        Log::warning('npm audit reported advisories.', [
            'exit' => $process->getExitCode(),
            'output' => $output,
        ]);
        $this->warn('npm audit reported advisories.');
    }

    private function executable(string $name): ?string
    {
        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $directory) {
            $path = $directory.DIRECTORY_SEPARATOR.$name;

            if (is_executable($path)) {
                return $path;
            }
        }

        return null;
    }

    private function composerBinary(): ?string
    {
        $binary = $this->option('binary');

        if (is_string($binary) && $binary !== '') {
            return is_executable($binary) ? $binary : null;
        }

        return $this->executable('composer');
    }
}
