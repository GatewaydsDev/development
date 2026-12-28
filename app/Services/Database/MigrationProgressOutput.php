<?php

namespace App\Services\Database;

use Symfony\Component\Console\Output\Output;

class MigrationProgressOutput extends Output
{
    private ?string $current = null;

    /**
     * @param  callable(string, string, string): void  $report
     */
    public function __construct(private $report)
    {
        parent::__construct(self::VERBOSITY_NORMAL, true);
    }

    protected function doWrite(string $message, bool $newline): void
    {
        $plain = trim((string) preg_replace('/\e\[[\d;]*m|<[^>]*>/', '', $message));

        if ($plain === '') {
            return;
        }

        if (preg_match('/(\d{4}_\d{2}_\d{2}_\d{6}_[A-Za-z0-9_]+)/', $plain, $match) === 1) {
            $this->current = $match[1];
            ($this->report)('migration:'.$this->current, 'running', 'Applying '.$this->current);
        }

        if ($this->current !== null && str_contains($plain, 'DONE')) {
            ($this->report)('migration:'.$this->current, 'done', 'Applied '.$this->current);
            $this->current = null;
        }

        if ($this->current !== null && str_contains($plain, 'FAIL')) {
            ($this->report)('migration:'.$this->current, 'error', 'Could not apply '.$this->current);
        }

        if (str_contains($plain, 'Nothing to migrate')) {
            ($this->report)('schema', 'done', 'Schema migrations are already applied.');
        }
    }
}
