<?php

namespace App\Services\Database;

class EnvDatabaseFile
{
    /**
     * @param  array<string, string>  $values
     */
    public function write(string $path, array $values): void
    {
        $contents = is_file($path) ? (string) file_get_contents($path) : '';
        $lines = $contents === '' ? [] : preg_split("/\r\n|\n|\r/", $contents);
        $lines = $lines === false ? [] : $lines;
        $pending = $values;

        foreach ($lines as $index => $line) {
            if (! preg_match('/^\s*([A-Z0-9_]+)\s*=/', $line, $match)) {
                continue;
            }

            $key = $match[1];

            if (! array_key_exists($key, $pending)) {
                continue;
            }

            $lines[$index] = $key.'='.$this->format($pending[$key]);
            unset($pending[$key]);
        }

        foreach ($pending as $key => $value) {
            $lines[] = $key.'='.$this->format($value);
        }

        $text = implode(PHP_EOL, $lines);
        if ($text !== '' && ! str_ends_with($text, PHP_EOL)) {
            $text .= PHP_EOL;
        }

        file_put_contents($path, $text);
    }

    /**
     * @return array<string, string>
     */
    public function read(string $path): array
    {
        if (! is_file($path)) {
            return [];
        }

        $values = [];

        foreach (file($path, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            if (! preg_match('/^\s*([A-Z0-9_]+)\s*=\s*(.*)$/', $line, $match)) {
                continue;
            }

            $values[$match[1]] = trim($match[2], " \t\"'");
        }

        return $values;
    }

    private function format(string $value): string
    {
        if ($value === '' || preg_match('/[\s#\'"\\\\]/', $value) === 1) {
            return '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"';
        }

        return $value;
    }
}
