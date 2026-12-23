<?php

namespace App\Support;

use App\Models\Lead;
use App\Models\LeadRequestItem;

class LeadRequestScan
{
    /**
     * Door and window words the request is checked against, with the names that mean the same thing.
     *
     * @return list<array{term: string, group: string, aliases: list<string>}>
     */
    public static function catalog(): array
    {
        $equivalents = DrawingDescriptions::equivalents();
        $catalog = [];

        foreach (DrawingDescriptions::groups() as $group) {
            foreach ($group['words'] as $word) {
                $catalog[] = [
                    'term' => $word,
                    'group' => $group['label'],
                    'aliases' => array_values(array_unique(array_merge([$word], $equivalents[$word] ?? []))),
                ];
            }
        }

        return $catalog;
    }

    /**
     * @return list<array{term: string, group: string, excerpt: string}>
     */
    public static function findings(?string $html): array
    {
        $plain = self::plain($html ?? '');

        if ($plain === '') {
            return [];
        }

        $haystack = mb_strtolower($plain);
        $source = strlen($haystack) === strlen($plain) ? $plain : $haystack;
        $hits = strlen($haystack) === strlen($plain) ? self::specificationHits($source) : [];

        foreach (self::catalog() as $entry) {
            foreach ($entry['aliases'] as $alias) {
                $canonical = mb_strtolower($alias) === mb_strtolower($entry['term']);

                foreach (self::spans($haystack, $alias) as $span) {
                    $hits[] = [
                        'term' => $entry['term'],
                        'group' => $entry['group'],
                        'start' => $span['start'],
                        'end' => $span['end'],
                        'canonical' => $canonical,
                    ];
                }
            }
        }

        $byTerm = [];

        foreach ($hits as $hit) {
            $term = $hit['term'];
            $byTerm[$term]['group'] = $hit['group'];
            $byTerm[$term]['spans'][] = ['start' => $hit['start'], 'end' => $hit['end']];
            $length = $hit['end'] - $hit['start'];
            $byTerm[$term]['longest'] = max($byTerm[$term]['longest'] ?? 0, $length);
            $byTerm[$term]['canonical'] = ($byTerm[$term]['canonical'] ?? false) || $hit['canonical'];
        }

        uasort($byTerm, function (array $left, array $right): int {
            if ($left['longest'] !== $right['longest']) {
                return $right['longest'] <=> $left['longest'];
            }

            return ($right['canonical'] <=> $left['canonical']);
        });

        $covered = [];
        $findings = [];

        foreach ($byTerm as $info) {
            $free = array_values(array_filter(
                $info['spans'],
                fn (array $span): bool => ! self::covered($span, $covered),
            ));

            if ($free === []) {
                continue;
            }

            $covered = array_merge($covered, $info['spans']);
            $findings[] = [
                'start' => $free[0]['start'],
                'group' => $info['group'],
            ];
        }

        $passages = self::passages($source);
        $grouped = [];

        foreach ($findings as $finding) {
            $passage = self::passageContaining($passages, $finding['start']);
            $text = $passage['text'] ?? self::excerpt($source, $finding['start'], $finding['start']);
            $key = $passage['start'] ?? $finding['start'];

            if ($text === '' || isset($grouped[$key])) {
                continue;
            }

            $grouped[$key] = [
                'term' => $text,
                'group' => $finding['group'],
                'excerpt' => $text,
            ];
        }

        ksort($grouped);

        return array_values($grouped);
    }

    /**
     * Findings for a saved lead, keeping an earlier approval when the same word is still in the request.
     *
     * @return list<array{term: string, group: string, excerpt: string, status: string}>
     */
    public static function forLead(Lead $lead, ?array $savedItems = null): array
    {
        $saved = $savedItems !== null
            ? collect($savedItems)->map(fn (mixed $item): object => (object) (is_array($item) ? $item : []))->keyBy('term')
            : ($lead->exists
                ? $lead->requestItems()->get()->keyBy('term')
                : collect());

        $findings = array_map(function (array $finding) use ($saved): array {
            $status = $saved->get($finding['term'])?->status ?? LeadRequestItem::PENDING;

            if (! in_array($status, LeadRequestItem::STATUSES, true)) {
                $status = LeadRequestItem::PENDING;
            }

            return [
                'term' => $finding['term'],
                'group' => $finding['group'],
                'excerpt' => $finding['excerpt'],
                'status' => $status,
            ];
        }, self::findings($lead->message));

        $known = [];

        foreach ($findings as $finding) {
            $known[self::collapse($finding['term'])] = true;
        }

        $plain = self::collapse(self::plain($lead->message));

        foreach ($saved as $item) {
            if ($item->group_label !== 'Selected') {
                continue;
            }

            $term = self::collapse($item->term);

            if ($term === '' || isset($known[$term]) || ! str_contains($plain, $term)) {
                continue;
            }

            $known[$term] = true;
            $status = in_array($item->status, LeadRequestItem::STATUSES, true)
                ? $item->status
                : LeadRequestItem::PENDING;
            $findings[] = [
                'term' => $term,
                'group' => 'Selected',
                'excerpt' => $term,
                'status' => $status,
            ];
        }

        return $findings;
    }

    public static function collapse(string $value): string
    {
        $value = str_replace("\u{00A0}", ' ', $value);

        return trim((string) (preg_replace('/\s+/u', ' ', $value) ?? $value));
    }

    /**
     * The customer's own wording when that selection is still in the request.
     */
    public static function selectionIn(?string $html, string $term): ?string
    {
        $needle = self::collapse($term);

        if (mb_strlen($needle) < 3) {
            return null;
        }

        $haystack = self::collapse(self::plain($html));
        $at = mb_stripos($haystack, $needle);

        if ($at === false) {
            return null;
        }

        return mb_substr($haystack, $at, mb_strlen($needle));
    }

    public static function plain(?string $html): string
    {
        $text = preg_replace('/<br\s*\/?>/i', "\n", (string) $html) ?? (string) $html;
        $text = preg_replace('/<\/p>/i', "\n", $text) ?? $text;
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace(
            ["\u{2018}", "\u{2019}", "\u{2032}", "\u{201C}", "\u{201D}", "\u{2033}", "\u{00D7}"],
            ["'", "'", "'", '"', '"', '"', 'x'],
            $text,
        );
        $text = preg_replace('/[ \t]+/', ' ', $text) ?? $text;

        return trim($text);
    }

    /**
     * Counts, sizes, ratings, and hardware written the way a customer asks for a door.
     *
     * @return list<array{term: string, group: string, start: int, end: int, canonical: bool}>
     */
    private static function specificationHits(string $source): array
    {
        $hits = [];
        $size = '(?:\d+\s*\'\s*-\s*\d+\s*"|\d+(?:\.\d+)?\s*")\s*x\s*(?:\d+\s*\'\s*-\s*\d+\s*"|\d+(?:\.\d+)?\s*")';

        self::addPattern(
            $hits,
            $source,
            '/\d+\s+(?:complete\s+)?(?:hollow\s+metal|metal|hm)\s+door\s+assembl(?:y|ies)(?:\s*:\s*(?:\d+\s+at\s+'.$size.'(?:\s*(?:,|and)\s*)?)+)?/iu',
            'Assemblies',
        );
        self::addPattern($hits, $source, '/\bnot\s+fire\s+rated\b|\bnon[-\s]?fire\s+rated\b|\b\d+\s*(?:minute|min)\.?\s+fire\s+rated\b|\bfire\s+rated\b/iu', 'Rating');
        self::addPattern($hits, $source, '/\bwelded\s+frames?(?:\s+with\s+drywall\s+returns?)?/iu', 'Frames');
        self::addPattern($hits, $source, '/\bdrywall\s+returns?\b/iu', 'Frames');
        self::addPattern($hits, $source, '/\bseamless\s+(?:door\s+)?edges?\b/iu', 'Door edges');
        self::addPattern($hits, $source, '/\bperimeter\s+sound\s+seals?\b/iu', 'Hardware');
        self::addPattern($hits, $source, '/\bsound\s+seals?\b/iu', 'Hardware');
        self::addPattern($hits, $source, '/\bautomatic\s+door\s+bottoms?\b/iu', 'Hardware');
        self::addPattern($hits, $source, '/\bdoor\s+bottoms?\b/iu', 'Hardware');
        self::addPattern($hits, $source, '/\bcam[-\s]lift\s+hinges?\b/iu', 'Hardware', 'cam-lift hinges');
        self::addPattern($hits, $source, '/\bsurface[-\s]mounted\s+closers?\b/iu', 'Hardware', 'surface-mounted closers');
        self::addPattern($hits, $source, '/\bpassage[-\s]function\s+locksets?\b|\bpassage\s+locksets?\b/iu', 'Hardware', 'passage-function locksets');

        if (preg_match_all('/\bvision\s+lites?\b(?!\s+included)/iu', $source, $matches, PREG_OFFSET_CAPTURE) > 0) {
            foreach ($matches[0] as $match) {
                $start = $match[1];
                $region = substr($source, $start, 220);
                $blank = strpos($region, "\n\n");

                if ($blank !== false) {
                    $region = substr($region, 0, $blank);
                }

                $end = $start + strlen($match[0]);
                $sizeLabel = '';

                if (preg_match('/\d+(?:\.\d+)?\s*"\s*x\s*\d+(?:\.\d+)?\s*"/iu', $region, $sizeMatch, PREG_OFFSET_CAPTURE) === 1) {
                    $end = max($end, $start + $sizeMatch[0][1] + strlen($sizeMatch[0][0]));
                    $sizeLabel = ' '.trim((string) (preg_replace('/\s+/', ' ', $sizeMatch[0][0]) ?? $sizeMatch[0][0]));
                }

                $shape = '';
                $lowerRegion = mb_strtolower($region);

                if (preg_match_all('/\b(?:rectangular|porthole)\b/iu', $region, $shapeMatches, PREG_OFFSET_CAPTURE) > 0) {
                    $last = $shapeMatches[0][count($shapeMatches[0]) - 1];
                    $end = max($end, $start + $last[1] + strlen($last[0]));
                    $hasRectangular = str_contains($lowerRegion, 'rectangular');
                    $hasPorthole = str_contains($lowerRegion, 'porthole');
                    $shape = $hasRectangular && $hasPorthole ? ', rectangular or porthole' : ($hasPorthole ? ', porthole' : ', rectangular');
                }

                $hits[] = [
                    'term' => 'vision lite'.$sizeLabel.$shape,
                    'group' => 'Vision',
                    'start' => $start,
                    'end' => $end,
                    'canonical' => true,
                ];
            }
        }

        if (preg_match_all('/\bSTC\s*\d{2}(?:\s*-\s*\d{2})?/iu', $source, $matches, PREG_OFFSET_CAPTURE) > 0) {
            foreach ($matches[0] as $match) {
                $start = $match[1];
                $end = $start + strlen($match[0]);
                $rating = strtoupper(trim((string) (preg_replace('/\s+/', ' ', $match[0]) ?? $match[0])));
                $rating = (string) (preg_replace('/\s*-\s*/', '-', $rating) ?? $rating);
                $ahead = substr($source, $end, 140);
                $term = $rating;

                if (preg_match('/\bASTM\s+[A-Z]\d+(?:\s*\/\s*[A-Z]\d+)*/iu', $ahead, $astm, PREG_OFFSET_CAPTURE) === 1) {
                    $astmText = strtoupper(trim((string) (preg_replace('/\s+/', ' ', $astm[0][0]) ?? $astm[0][0])));
                    $end = $end + $astm[0][1] + strlen($astm[0][0]);
                    $term = $rating.', tested per '.$astmText;
                }

                $hits[] = [
                    'term' => $term,
                    'group' => 'Acoustic',
                    'start' => $start,
                    'end' => $end,
                    'canonical' => true,
                ];
            }
        }

        return $hits;
    }

    /**
     * @param  list<array{term: string, group: string, start: int, end: int, canonical: bool}>  $hits
     */
    private static function addPattern(array &$hits, string $source, string $pattern, string $group, ?string $term = null): void
    {
        if (preg_match_all($pattern, $source, $matches, PREG_OFFSET_CAPTURE) < 1) {
            return;
        }

        foreach ($matches[0] as $match) {
            $start = $match[1];
            $end = $start + strlen($match[0]);
            $label = $term ?? mb_strtolower(self::sliceTerm($source, $start, $end));

            if ($label === '') {
                continue;
            }

            $hits[] = [
                'term' => $label,
                'group' => $group,
                'start' => $start,
                'end' => $end,
                'canonical' => true,
            ];
        }
    }

    private static function sliceTerm(string $source, int $start, int $end): string
    {
        $term = trim(substr($source, $start, max(0, $end - $start)));
        $term = trim((string) (preg_replace('/\s+/', ' ', $term) ?? $term), " \t\n\r\0\x0B.;");

        if (strlen($term) > 240) {
            $term = rtrim(substr($term, 0, 237)).'…';
        }

        return $term;
    }

    /**
     * The customer's own lines, with a wrapped continuation kept on the line it belongs to.
     *
     * @return list<array{start: int, end: int, text: string}>
     */
    private static function passages(string $source): array
    {
        $lines = preg_split("/\n/", $source) ?: [];
        $passages = [];
        $offset = 0;
        $current = null;

        foreach ($lines as $index => $line) {
            $trimmed = trim($line);

            if ($trimmed === '') {
                if ($current !== null) {
                    $passages[] = $current;
                    $current = null;
                }
            } else {
                $continuation = $current !== null && (str_starts_with($trimmed, '(') || str_starts_with($trimmed, '[') || preg_match('/^[a-z]/u', $trimmed) === 1);
                $leading = strlen($line) - strlen(ltrim($line, " \t"));

                if ($current === null || ! $continuation) {
                    if ($current !== null) {
                        $passages[] = $current;
                    }

                    $current = [
                        'start' => $offset + $leading,
                        'end' => $offset + strlen($line),
                        'text' => $trimmed,
                    ];
                } else {
                    $current['end'] = $offset + strlen($line);
                    $current['text'] = $current['text']."\n".$trimmed;
                }
            }

            $offset += strlen($line) + ($index === array_key_last($lines) ? 0 : 1);
        }

        if ($current !== null) {
            $passages[] = $current;
        }

        return $passages;
    }

    /**
     * @param  list<array{start: int, end: int, text: string}>  $passages
     * @return array{start: int, end: int, text: string}|null
     */
    private static function passageContaining(array $passages, int $start): ?array
    {
        foreach ($passages as $passage) {
            if ($start >= $passage['start'] && $start < $passage['end']) {
                return $passage;
            }
        }

        return null;
    }

    /**
     * @return list<array{start: int, end: int}>
     */
    private static function spans(string $haystack, string $alias): array
    {
        $alias = mb_strtolower(trim($alias));

        if ($alias === '' || mb_strlen($alias) < 3) {
            return [];
        }

        $pattern = '/(?<![a-z0-9])'.preg_quote($alias, '/').'s?(?![a-z0-9])/iu';

        if (preg_match_all($pattern, $haystack, $matches, PREG_OFFSET_CAPTURE) < 1) {
            return [];
        }

        $spans = [];

        foreach ($matches[0] as $match) {
            $spans[] = [
                'start' => $match[1],
                'end' => $match[1] + strlen($match[0]),
            ];
        }

        return $spans;
    }

    /**
     * @param  array{start: int, end: int}  $span
     * @param  list<array{start: int, end: int}>  $covered
     */
    private static function covered(array $span, array $covered): bool
    {
        $length = $span['end'] - $span['start'];

        foreach ($covered as $other) {
            $otherLength = $other['end'] - $other['start'];

            if ($span['start'] >= $other['start'] && $span['end'] <= $other['end'] && $length <= $otherLength) {
                return true;
            }
        }

        return false;
    }

    private static function excerpt(string $text, int $start, int $end): string
    {
        $length = strlen($text);
        $from = $start;

        while ($from > 0 && ($start - $from) < 90) {
            $previous = $text[$from - 1];

            if ($previous === "\n" || $previous === '.' || $previous === '!' || $previous === '?') {
                break;
            }

            $from--;
        }

        $to = $end;

        while ($to < $length && ($to - $end) < 90) {
            $current = $text[$to];

            if ($current === "\n" || $current === '.' || $current === '!' || $current === '?') {
                break;
            }

            $to++;
        }

        $snippet = trim(substr($text, $from, max(0, $to - $from)));
        $snippet = trim((string) (preg_replace('/\s+/', ' ', $snippet) ?? $snippet), " \t\n\r\0\x0B-–—");

        if (strlen($snippet) > 180) {
            $snippet = rtrim(substr($snippet, 0, 177)).'…';
        }

        return $snippet;
    }
}
