<?php

namespace App\Services\Database;

class MysqlSqlTranslator
{
    /**
     * @return array{name: string, sql: string}
     */
    public function view(string $createStatement): array
    {
        if (preg_match('/\bVIEW\s+`([^`]+)`\s+AS\s+(.+)$/is', $createStatement, $match) !== 1) {
            throw new \InvalidArgumentException('The view definition could not be read.');
        }

        $name = $match[1];
        $body = $this->rewrite($match[2]);

        return [
            'name' => $name,
            'sql' => 'CREATE VIEW "'.$name.'" AS '.$body,
        ];
    }

    public function rewrite(string $sql): string
    {
        $sql = str_replace('`', '"', $sql);
        $sql = (string) preg_replace('/\bcharset\s+utf8mb4\b/i', '', $sql);
        $sql = (string) preg_replace('/\s+as\s+("?[A-Za-z0-9_]+"?)\s*=\s*1\b/i', ' AS ($1)::int = 1', $sql);
        $sql = (string) preg_replace('/\(\s*("?[A-Za-z_][A-Za-z0-9_]*"(?:\."?[A-Za-z_][A-Za-z0-9_]*")?)\s*=\s*1\s*\)/', '(($1)::int = 1)', $sql);
        $sql = (string) preg_replace('/\(\s*("?[A-Za-z_][A-Za-z0-9_]*"(?:\."?[A-Za-z_][A-Za-z0-9_]*")?)\s*=\s*0\s*\)/', '(($1)::int = 0)', $sql);
        $sql = (string) preg_replace('/\binterval\s+(\d+)\s+(year|month|day|hour|minute|second)\b/i', "interval '\$1 \$2'", $sql);
        $sql = (string) preg_replace('/("(?:[A-Za-z0-9_]+"\.")?(?:[A-Za-z0-9_]*uuid[A-Za-z0-9_]*)")\s+AS\b/i', '($1)::text AS', $sql);

        $guard = 0;

        while ($guard++ < 8000) {
            $replaced = $this->replaceInnermost($sql);

            if ($replaced === null) {
                break;
            }

            $sql = $replaced;
        }

        $sql = (string) preg_replace("/(#>>\\s+'[^']+'\\s*\)*\\s*=\\s*)true\\b/i", "$1'true'", $sql);
        $sql = (string) preg_replace("/(#>>\\s+'[^']+'\\s*\)*\\s*=\\s*)false\\b/i", "$1'false'", $sql);

        return $sql;
    }

    private function replaceInnermost(string $sql): ?string
    {
        $found = preg_match_all('/\b([A-Za-z_][A-Za-z0-9_]*)\s*\(/', $sql, $matches, PREG_OFFSET_CAPTURE);

        if ($found === false || $found === 0) {
            return null;
        }

        foreach ($matches[1] as $index => $name) {
            $function = strtolower($name[0]);

            if (! $this->known($function)) {
                continue;
            }

            $open = (int) $matches[0][$index][1] + strlen($matches[0][$index][0]) - 1;
            $close = $this->closingParen($sql, $open);

            if ($close === null) {
                continue;
            }

            $inner = substr($sql, $open + 1, $close - $open - 1);

            if ($this->containsKnownCall($inner)) {
                continue;
            }

            $start = (int) $name[1];
            $rewritten = $this->call($function, $inner);

            return substr($sql, 0, $start).$rewritten.substr($sql, $close + 1);
        }

        return null;
    }

    private function known(string $function): bool
    {
        return in_array($function, [
            'date_format', 'curdate', 'now', 'if', 'json_object', 'json_array', 'json_arrayagg',
            'json_extract', 'json_unquote', 'json_length', 'json_merge_patch', 'group_concat',
            'elt', 'weekday', 'substring_index', 'aes_decrypt', 'cast', 'to_days',
        ], true);
    }

    private function containsKnownCall(string $sql): bool
    {
        if (preg_match_all('/\b([A-Za-z_][A-Za-z0-9_]*)\s*\(/', $sql, $matches) !== 1) {
            return false;
        }

        foreach ($matches[1] as $name) {
            if ($this->known(strtolower($name))) {
                return true;
            }
        }

        return false;
    }

    private function call(string $function, string $args): string
    {
        $args = trim($args);

        return match ($function) {
            'curdate' => 'CURRENT_DATE',
            'now' => 'CURRENT_TIMESTAMP',
            'to_days' => '('.$args.'::date - DATE \'0001-01-01\')',
            'weekday' => '(((EXTRACT(ISODOW FROM '.$args.')::int + 6) % 7))',
            'json_unquote' => '('.$args.')',
            'json_length' => 'json_array_length(('.$args.')::json)',
            'json_arrayagg' => 'json_agg('.$args.')',
            'json_object' => $this->jsonBuild('json_build_object', $args),
            'json_array' => $this->jsonBuild('json_build_array', $args),
            'aes_decrypt' => 'mysql_aes_decrypt('.$args.')',
            'date_format' => $this->dateFormat($args),
            'if' => $this->ifCall($args),
            'json_extract' => $this->jsonExtract($args),
            'json_merge_patch' => $this->jsonMerge($args),
            'group_concat' => $this->groupConcat($args),
            'elt' => $this->elt($args),
            'substring_index' => $this->substringIndex($args),
            'cast' => $this->cast($args),
            default => $function.'('.$args.')',
        };
    }

    private function dateFormat(string $args): string
    {
        $parts = $this->splitArgs($args);
        $expression = $parts[0] ?? $args;
        $format = strtolower(trim($parts[1] ?? "''", " '"));
        $map = [
            '%m/%d/%y %l:%i %p' => 'MM/DD/YYYY FMHH12:MI AM',
            '%m/%d/%y' => 'MM/DD/YYYY',
            '%y-%m-%d' => 'YYYY-MM-DD',
            '%y-%m-%d %h:%i:%s' => 'YYYY-MM-DD HH24:MI:SS',
        ];
        $pattern = $map[$format] ?? 'YYYY-MM-DD';

        return 'to_char('.$expression.', \''.$pattern.'\')';
    }

    private function ifCall(string $args): string
    {
        $parts = $this->splitArgs($args);

        return 'CASE WHEN '.($parts[0] ?? 'false').' THEN '.($parts[1] ?? 'NULL').' ELSE '.($parts[2] ?? 'NULL').' END';
    }

    private function jsonBuild(string $function, string $args): string
    {
        $parts = $this->splitArgs($args);

        if (count($parts) <= 100) {
            return $function.'('.implode(', ', $parts).')';
        }

        $groups = array_chunk($parts, 100);
        $built = array_map(
            fn (array $group): string => $function.'('.implode(', ', $group).')',
            $groups,
        );

        if ($function === 'json_build_array') {
            return '('.implode(' || ', array_map(
                fn (string $piece): string => '('.$piece.')::jsonb',
                $built,
            )).')::json';
        }

        return '('.implode(' || ', array_map(
            fn (string $piece): string => '('.$piece.')::jsonb',
            $built,
        )).')::json';
    }

    private function jsonExtract(string $args): string
    {
        $parts = $this->splitArgs($args);
        $document = $parts[0] ?? 'NULL';
        $path = trim($parts[1] ?? "'$'");
        $path = trim($path, "'");
        $path = preg_replace('/^\$\.?/', '', $path) ?? '';
        $split = $path === '' ? [] : preg_split('/\./', $path);
        $pieces = is_array($split) ? $split : [];
        $pgPath = '{'.implode(',', $pieces).'}';

        return '(('.$document.')::jsonb #>> \''.$pgPath.'\')';
    }

    private function jsonMerge(string $args): string
    {
        $parts = $this->splitArgs($args);
        $left = $parts[0] ?? '\'{}\'';
        $right = $parts[1] ?? '\'{}\'';

        return '((COALESCE(('.$left.')::jsonb, \'{}\'::jsonb) || COALESCE(('.$right.')::jsonb, \'{}\'::jsonb))::json)';
    }

    private function groupConcat(string $args): string
    {
        $distinct = '';

        if (preg_match('/^\s*distinct\s+/i', $args) === 1) {
            $distinct = 'DISTINCT ';
            $args = (string) preg_replace('/^\s*distinct\s+/i', '', $args);
        }

        $separator = "','";

        if (preg_match('/\s+separator\s+(\'(?:\'\'|[^\'])*\')\s*$/i', $args, $match) === 1) {
            $separator = $match[1];
            $args = (string) preg_replace('/\s+separator\s+\'(?:\'\'|[^\'])*\'\s*$/i', '', $args);
        }

        $order = '';

        if (preg_match('/\s+order\s+by\s+(.+)$/is', $args, $match) === 1) {
            $order = ' ORDER BY '.$match[1];
            $args = (string) preg_replace('/\s+order\s+by\s+.+$/is', '', $args);
        }

        return 'string_agg('.$distinct.'('.$args.')::text, '.$separator.$order.')';
    }

    private function elt(string $args): string
    {
        $parts = $this->splitArgs($args);
        $index = array_shift($parts) ?? '1';

        return '(ARRAY['.implode(', ', $parts).'])['.$index.']';
    }

    private function substringIndex(string $args): string
    {
        $parts = $this->splitArgs($args);
        $value = $parts[0] ?? "''";
        $delimiter = $parts[1] ?? "''";
        $count = trim($parts[2] ?? '1');

        $negative = str_contains($count, '-') || str_contains($count, '(');
        $places = preg_replace('/\D/', '', $count) ?: '1';

        if ($negative) {
            return 'reverse(split_part(reverse(('.$value.')::text), '.$delimiter.', '.$places.'))';
        }

        return 'split_part(('.$value.')::text, '.$delimiter.', '.$places.')';
    }

    private function cast(string $args): string
    {
        if (preg_match('/^(.+)\s+as\s+(.+)$/is', $args, $match) !== 1) {
            return 'CAST('.$args.')';
        }

        $expression = trim($match[1]);
        $type = strtolower(trim($match[2]));

        if ($expression === 'true' && str_contains($type, 'json')) {
            return '\'true\'::json';
        }

        if ($expression === 'false' && str_contains($type, 'json')) {
            return '\'false\'::json';
        }

        $postgres = match (true) {
            str_contains($type, 'json') => 'json',
            str_starts_with($type, 'char'), str_starts_with($type, 'varchar'), $type === 'text' => 'text',
            str_starts_with($type, 'signed'), str_starts_with($type, 'unsigned'), str_starts_with($type, 'int') => 'bigint',
            str_starts_with($type, 'date') && ! str_contains($type, 'time') => 'date',
            str_contains($type, 'time') => 'timestamp',
            str_starts_with($type, 'decimal'), str_starts_with($type, 'numeric') => 'numeric',
            default => 'text',
        };

        return '('.$expression.')::'.$postgres;
    }

    /**
     * @return list<string>
     */
    private function splitArgs(string $args): array
    {
        $parts = [];
        $current = '';
        $depth = 0;
        $quote = false;
        $length = strlen($args);

        for ($index = 0; $index < $length; $index++) {
            $character = $args[$index];

            if ($character === "'") {
                $current .= $character;

                if ($quote && ($index + 1) < $length && $args[$index + 1] === "'") {
                    $current .= "'";
                    $index++;

                    continue;
                }

                $quote = ! $quote;

                continue;
            }

            if (! $quote && $character === '(') {
                $depth++;
            }

            if (! $quote && $character === ')') {
                $depth--;
            }

            if (! $quote && $depth === 0 && $character === ',') {
                $parts[] = trim($current);
                $current = '';

                continue;
            }

            $current .= $character;
        }

        if (trim($current) !== '') {
            $parts[] = trim($current);
        }

        return $parts;
    }

    private function closingParen(string $sql, int $open): ?int
    {
        $depth = 0;
        $quote = false;
        $length = strlen($sql);

        for ($index = $open; $index < $length; $index++) {
            $character = $sql[$index];

            if ($character === "'") {
                if ($quote && ($index + 1) < $length && $sql[$index + 1] === "'") {
                    $index++;

                    continue;
                }

                $quote = ! $quote;

                continue;
            }

            if ($quote) {
                continue;
            }

            if ($character === '(') {
                $depth++;
            }

            if ($character === ')') {
                $depth--;

                if ($depth === 0) {
                    return $index;
                }
            }
        }

        return null;
    }
}
