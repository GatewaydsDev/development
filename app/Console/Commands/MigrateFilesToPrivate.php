<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class MigrateFilesToPrivate extends Command
{
    protected $signature = 'files:migrate-to-private
                            {--dry-run : Report changes without writing, updating, or deleting files}';

    protected $description = 'Copy sensitive files from public storage into the private disk, then remove the public copy only after the private file matches';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $moved = 0;
        $removed = 0;
        $normalized = 0;
        $missing = 0;
        $kept = 0;

        foreach ([
            ['project_addendums', 'document_path'],
            ['takeoff_documents', 'storage_path'],
            ['takeoff_supplier_quotes', 'storage_path'],
            ['supplier_quotations', 'storage_path'],
            ['addendum_readings', 'document_path'],
            ['internal_message_attachments', 'path'],
        ] as [$table, $column]) {
            $counts = $this->migrateTable($table, $column, $dryRun);
            $moved += $counts['moved'];
            $removed += $counts['removed'];
            $normalized += $counts['normalized'];
            $missing += $counts['missing'];
            $kept += $counts['kept'];
        }

        $prefix = $dryRun ? 'Dry run. ' : '';
        $this->info("{$prefix}Moved {$moved}, removed {$removed} verified public copies, normalized {$normalized} paths, missing {$missing}, left {$kept} in place.");

        return self::SUCCESS;
    }

    /**
     * @return array{moved: int, removed: int, normalized: int, missing: int, kept: int}
     */
    private function migrateTable(string $table, string $column, bool $dryRun): array
    {
        $counts = ['moved' => 0, 'removed' => 0, 'normalized' => 0, 'missing' => 0, 'kept' => 0];

        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
            return $counts;
        }

        $public = Storage::disk('public');
        $private = Storage::disk('local');

        DB::table($table)
            ->whereNotNull($column)
            ->where($column, '!=', '')
            ->orderBy('id')
            ->select(['id', $column])
            ->lazyById()
            ->each(function (object $row) use ($table, $column, $dryRun, $public, $private, &$counts): void {
                $stored = (string) $row->{$column};
                $relative = $this->relativePath($stored);
                $label = "{$table} #{$row->id} {$relative}";

                if ($relative === '') {
                    $this->warn("Missing {$label}");
                    Log::warning('files:migrate-to-private missing file', ['table' => $table, 'id' => $row->id, 'path' => $stored]);
                    $counts['missing']++;

                    return;
                }

                $onPublic = $public->exists($relative);
                $onPrivate = $private->exists($relative);

                if (! $onPublic && ! $onPrivate) {
                    $this->warn("Missing {$label}");
                    Log::warning('files:migrate-to-private missing file', ['table' => $table, 'id' => $row->id, 'path' => $relative]);
                    $counts['missing']++;

                    return;
                }

                if ($onPublic && $onPrivate && ! $this->sameFile($public->get($relative), $private->get($relative))) {
                    $this->warn("Left public file in place; private copy does not match {$label}");
                    Log::warning('files:migrate-to-private mismatched copy', ['table' => $table, 'id' => $row->id, 'path' => $relative]);
                    $counts['kept']++;

                    return;
                }

                if ($onPublic && ! $onPrivate) {
                    if ($dryRun) {
                        $this->line("Would copy {$label} to private storage and remove the public file after it matches");
                        $counts['moved']++;

                        return;
                    }

                    $payload = $public->get($relative);
                    $private->put($relative, $payload);

                    if (! $private->exists($relative) || ! $this->sameFile($payload, $private->get($relative))) {
                        $this->warn("Left public file in place; private copy failed verification {$label}");
                        Log::warning('files:migrate-to-private verification failed', ['table' => $table, 'id' => $row->id, 'path' => $relative]);
                        $counts['kept']++;

                        return;
                    }

                    $public->delete($relative);
                    $this->writePath($table, $column, (int) $row->id, $stored, $relative);
                    $this->line("Moved {$label}");
                    $counts['moved']++;

                    return;
                }

                if ($onPublic && $onPrivate) {
                    if ($dryRun) {
                        $this->line("Would remove verified public copy {$label}");
                    } else {
                        $public->delete($relative);
                        $this->line("Removed verified public copy {$label}");
                    }
                    $counts['removed']++;
                }

                if ($stored !== $relative) {
                    if ($dryRun) {
                        $this->line("Would store {$label} as {$relative}");
                    } else {
                        $this->writePath($table, $column, (int) $row->id, $stored, $relative);
                    }
                    $counts['normalized']++;
                }
            });

        return $counts;
    }

    private function writePath(string $table, string $column, int $id, string $stored, string $relative): void
    {
        if ($stored === $relative) {
            return;
        }

        DB::table($table)->where('id', $id)->update([$column => $relative]);
    }

    private function sameFile(mixed $left, mixed $right): bool
    {
        if (! is_string($left) || ! is_string($right)) {
            return false;
        }

        return hash('sha256', $left) === hash('sha256', $right);
    }

    private function relativePath(string $path): string
    {
        $path = str_replace('\\', '/', trim($path));

        if (preg_match('#(?:^|/)storage/(.+)$#', $path, $matches) === 1) {
            $path = $matches[1];
        }

        $path = ltrim($path, '/');

        if (str_starts_with($path, 'public/')) {
            $path = substr($path, strlen('public/'));
        }

        return ltrim($path, '/');
    }
}
