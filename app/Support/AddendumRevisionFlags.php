<?php

namespace App\Support;

class AddendumRevisionFlags
{
    /**
     * Stamp each match with its page and addendum, then add revision flags.
     *
     * @param  list<array{location: string, text: string}>  $pages
     * @param  array{findings: list<array<string, mixed>>, counts: array<string, int>, missing: list<string>, page_count: int}  $result
     * @return array{findings: list<array<string, mixed>>, counts: array<string, int>, missing: list<string>, page_count: int}
     */
    public function apply(array $pages, array $result, ?string $title = null): array
    {
        $documentNumber = $this->addendumNumber($title);

        foreach ($pages as $page) {
            $documentNumber ??= $this->addendumNumber($page['text']);
        }

        $changes = [];
        $claims = [];

        foreach ($pages as $page) {
            $pageNumber = $this->pageNumber($page['location']);
            $addendum = $this->addendumNumber($page['text']) ?? $documentNumber;
            $section = $this->sectionName($page['text']);

            foreach ($this->detect($page['text']) as $change) {
                $finding = [
                    'keyword' => $change['label'],
                    'matched' => $change['matched'],
                    'match_type' => 'change',
                    'change_type' => $change['change_type'],
                    'page' => $pageNumber,
                    'addendum_number' => $addendum,
                    'location' => $this->citation($page['location'], $addendum),
                    'quote' => $change['quote'],
                    'section' => $change['quote'],
                    'summary' => $change['summary'],
                    'review' => null,
                ];
                $changes[] = $finding;
                $claims[] = [
                    'index' => count($changes) - 1,
                    'subject' => $change['subject'],
                    'value' => $change['value'],
                    'page' => $pageNumber,
                    'section' => $section,
                    'addendum' => $addendum,
                ];
            }
        }

        $conflicts = $this->conflicts($claims);

        foreach ($conflicts as $conflict) {
            foreach ($conflict['indexes'] as $index) {
                $changes[$index]['review'] = 'Manual Review';
            }

            $changes[] = [
                'keyword' => 'Manual Review',
                'matched' => 'Manual Review',
                'match_type' => 'change',
                'change_type' => 'conflict',
                'page' => $conflict['page'],
                'addendum_number' => $conflict['addendum'],
                'location' => $this->citation($conflict['page'] ? 'Page '.$conflict['page'] : 'Document', $conflict['addendum']),
                'quote' => $conflict['summary'],
                'section' => $conflict['summary'],
                'summary' => $conflict['summary'],
                'review' => 'Manual Review',
            ];
        }

        foreach ($result['findings'] as $index => $finding) {
            $page = isset($finding['page']) ? (int) $finding['page'] : $this->pageNumber((string) ($finding['location'] ?? ''));
            $addendum = $this->numberForPage($pages, $page) ?? $documentNumber;
            $result['findings'][$index]['page'] = $page > 0 ? $page : ($finding['page'] ?? null);
            $result['findings'][$index]['addendum_number'] = $addendum;
            $result['findings'][$index]['change_type'] = $finding['change_type'] ?? null;
            $result['findings'][$index]['review'] = $finding['review'] ?? null;
        }

        $result['findings'] = [...$result['findings'], ...$changes];

        return $result;
    }

    /**
     * @param  list<array{index: int, subject: string, value: string, page: ?int, section: string, addendum: ?string}>  $claims
     * @return list<array{indexes: list<int>, page: ?int, addendum: ?string, summary: string}>
     */
    private function conflicts(array $claims): array
    {
        $groups = [];

        foreach ($claims as $claim) {
            if ($claim['subject'] === '') {
                continue;
            }

            $groups[$claim['subject']][] = $claim;
        }

        $conflicts = [];

        foreach ($groups as $subject => $rows) {
            $values = [];
            $sources = [];

            foreach ($rows as $row) {
                $values[$row['value']] = true;
                $sources[$row['page'].'|'.$row['section'].'|'.$row['addendum']] = true;
            }

            if (count($values) < 2 || count($sources) < 2) {
                continue;
            }

            $described = [];

            foreach ($rows as $row) {
                $where = array_filter([
                    $row['page'] ? 'page '.$row['page'] : null,
                    $row['section'] !== '' ? $row['section'] : null,
                    $row['addendum'] ? 'Addendum '.$row['addendum'] : null,
                ]);
                $described[] = $row['value'].($where !== [] ? ' ('.implode(', ', $where).')' : '');
            }

            $conflicts[] = [
                'indexes' => array_values(array_unique(array_map(fn (array $row): int => $row['index'], $rows))),
                'page' => $rows[0]['page'],
                'addendum' => $rows[0]['addendum'],
                'summary' => 'Conflicting revisions for '.$subject.': '.implode('; ', array_unique($described)).'.',
            ];
        }

        return $conflicts;
    }

    /**
     * @return list<array{label: string, change_type: string, matched: string, quote: string, summary: string, subject: string, value: string}>
     */
    private function detect(string $text): array
    {
        $found = [];

        $this->collect($found, $text, '/\b(?:opening|door|frame)\s*(?:no\.?|number|#)?\s*([A-Z]{0,3}-?\d{2,4}[A-Z]?)\b[^.\n]{0,90}\b(?:is\s+)?(?:deleted|omitted|removed|replaced)\b/i', function (array $match) use ($text): array {
            $id = $this->opening($match[1]);

            return $this->change('Deleted or replaced opening', 'deleted_opening', $match[0], $text, 'Opening '.$id.' is deleted or replaced.', 'opening '.$id, 'deleted');
        });

        $this->collect($found, $text, '/\b(?:deleted|omitted|removed|replaced)\b[^.\n]{0,60}\b(?:opening|door|frame)\s*(?:no\.?|number|#)?\s*([A-Z]{0,3}-?\d{2,4}[A-Z]?)\b/i', function (array $match) use ($text): array {
            $id = $this->opening($match[1]);

            return $this->change('Deleted or replaced opening', 'deleted_opening', $match[0], $text, 'Opening '.$id.' is deleted or replaced.', 'opening '.$id, 'deleted');
        });

        $this->collect($found, $text, '/\b(?:opening|door|frame)\s*(?:no\.?|number|#)?\s*([A-Z]{0,3}-?\d{2,4}[A-Z]?)\b[^\n.]{0,80}\b(?:quantity|qty)\b[^\n.]{0,40}\b(?:changed|revised|increased|decreased|reduced)\b[^\n.]{0,24}\b(?:from\s+(\d+)\s+to\s+(\d+)|to\s+(\d+))\b/i', function (array $match) use ($text): array {
            $id = $this->opening($match[1]);
            $value = ($match[3] ?? '') !== '' ? (string) $match[3] : (string) ($match[4] ?? '');

            return $this->change('Quantity change', 'quantity', $match[0], $text, 'Opening '.$id.' quantity is '.$value.'.', 'opening '.$id, 'quantity '.$value);
        });

        $this->collect($found, $text, '/\b(?:opening|door|frame)\s*(?:no\.?|number|#)?\s*([A-Z]{0,3}-?\d{2,4}[A-Z]?)\b[^\n.]{0,80}\b(fire|blast|ballistic|bullet|STC)\b[^\n.]{0,40}\b(?:rating|rated)\b[^\n.]{0,40}\b(?:revised|changed|modified|increased|decreased|now)\b[^\n.]{0,24}\bto\s+(\d+)\b/i', function (array $match) use ($text): ?array {
            $id = $this->opening($match[1]);
            $family = $this->ratingFamily($match[2]);
            $value = (string) $match[3];

            return $this->change('Rating change', 'rating', $match[0], $text, 'Opening '.$id.' '.$family.' rating is '.$value.'.', 'opening '.$id.' '.$family.' rating', $family.' '.$value);
        });

        $this->collect($found, $text, '/\b(?:bid date|bids?\s+are\s+due|receipt of bids|submission deadline|bid deadline)\b[^.\n]{0,80}/i', function (array $match) use ($text): array {
            $value = $this->when($match[0]);

            return $this->change('Bid or submission deadline', 'deadline', $match[0], $text, 'Bid or submission deadline'.($value !== '' ? ': '.$value : '').'.', 'bid deadline', $value !== '' ? $value : trim($match[0]));
        });

        $this->collect($found, $text, '/\bdeadline\b[^.\n]{0,60}\b(?:bid|bids|submission|submit)\b[^.\n]{0,40}/i', function (array $match) use ($text): array {
            $value = $this->when($match[0]);

            return $this->change('Bid or submission deadline', 'deadline', $match[0], $text, 'Bid or submission deadline'.($value !== '' ? ': '.$value : '').'.', 'bid deadline', $value !== '' ? $value : trim($match[0]));
        });

        return array_values($found);
    }

    /**
     * @param  array<string, array{label: string, change_type: string, matched: string, quote: string, summary: string, subject: string, value: string}>  $found
     * @param  callable(array<int, string>): ?array{label: string, change_type: string, matched: string, quote: string, summary: string, subject: string, value: string}  $build
     */
    private function collect(array &$found, string $text, string $pattern, callable $build): void
    {
        if (! preg_match_all($pattern, $text, $matches, PREG_SET_ORDER)) {
            return;
        }

        foreach ($matches as $match) {
            $change = $build($match);

            if ($change === null) {
                continue;
            }

            $key = $change['change_type'].'|'.$change['subject'].'|'.$change['value'];

            if (! isset($found[$key])) {
                $found[$key] = $change;
            }
        }
    }

    /**
     * @return array{label: string, change_type: string, matched: string, quote: string, summary: string, subject: string, value: string}
     */
    private function change(string $label, string $type, string $matched, string $text, string $summary, string $subject, string $value): array
    {
        $matched = trim(preg_replace('/\s+/', ' ', $matched) ?? $matched);

        return [
            'label' => $label,
            'change_type' => $type,
            'matched' => mb_substr($matched, 0, 180),
            'quote' => $this->sentence($text, $matched),
            'summary' => $summary,
            'subject' => mb_strtolower($subject),
            'value' => mb_strtolower(trim($value)),
        ];
    }

    private function sentence(string $text, string $matched): string
    {
        $line = preg_split('/\R/', $matched)[0] ?? $matched;
        $needle = trim($line) !== '' ? trim($line) : $matched;
        $offset = stripos($text, $needle);
        $start = $offset === false ? 0 : (int) $offset;
        $end = $start + strlen($matched);
        $length = strlen($text);

        while ($start > 0 && ! in_array($text[$start - 1], ['.', '!', '?', "\n"], true) && $offset !== false && ((int) $offset - $start) < 240) {
            $start--;
        }

        while ($end < $length && ! in_array($text[$end], ['.', '!', '?', "\n"], true) && ($end - $start) < 400) {
            $end++;
        }

        $quote = trim(substr($text, $start, max(1, $end - $start)));

        return mb_substr($quote !== '' ? $quote : $matched, 0, 500);
    }

    private function opening(string $id): string
    {
        return strtoupper(trim($id));
    }

    private function ratingFamily(string $family): string
    {
        $family = mb_strtolower($family);

        return match ($family) {
            'bullet' => 'ballistic',
            'stc' => 'STC',
            default => $family,
        };
    }

    private function when(string $text): string
    {
        if (preg_match('/\b(?:January|February|March|April|May|June|July|August|September|October|November|December)\s+\d{1,2},?\s+\d{4}\b/i', $text, $match)) {
            return $match[0];
        }

        if (preg_match('/\b\d{1,2}[\/\-]\d{1,2}[\/\-]\d{2,4}\b/', $text, $match)) {
            return $match[0];
        }

        return '';
    }

    /**
     * @param  list<array{location: string, text: string}>  $pages
     */
    private function numberForPage(array $pages, ?int $page): ?string
    {
        if ($page === null || $page < 1) {
            return null;
        }

        foreach ($pages as $item) {
            if ($this->pageNumber($item['location']) === $page) {
                return $this->addendumNumber($item['text']);
            }
        }

        return null;
    }

    private function addendumNumber(?string $text): ?string
    {
        if ($text === null || $text === '') {
            return null;
        }

        if (preg_match('/\baddend(?:um|a)\s*(?:no\.?|number|#)?\s*(\d{1,3})\b/i', $text, $match)) {
            return $match[1];
        }

        return null;
    }

    private function pageNumber(string $location): ?int
    {
        if (preg_match('/\bPage\s+(\d+)\b/i', $location, $match)) {
            return (int) $match[1];
        }

        return null;
    }

    private function sectionName(string $text): string
    {
        if (preg_match('/\b(door schedule|opening schedule|frame schedule|hardware sets?|door hardware)\b/i', $text, $match)) {
            return mb_strtolower($match[1]);
        }

        if (preg_match('/\b((?:section|article)\s+[A-Z0-9][A-Z0-9.\-]*)/i', $text, $match)) {
            return mb_strtolower($match[1]);
        }

        return '';
    }

    private function citation(string $location, ?string $addendum): string
    {
        if ($addendum === null || $addendum === '') {
            return $location;
        }

        if (stripos($location, 'addendum '.$addendum) !== false) {
            return $location;
        }

        return $location.', Addendum '.$addendum;
    }
}
