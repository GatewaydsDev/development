<?php

namespace App\Services\Documents;

class SheetIdentityReader
{
    /**
     * @param  list<array{text: string, x: float, y: float}>  $items
     * @return array{drawing_number: ?string, sheet_title: ?string, revision_label: ?string, project_name: ?string, kinds: list<string>}
     */
    public function read(array $items): array
    {
        $lines = [];

        foreach ($items as $item) {
            $text = trim($item['text']);

            if ($text !== '') {
                $lines[] = $text;
            }
        }

        $blob = implode("\n", $lines);
        $kinds = [];

        if (preg_match('/door\s*(?:and\s+|\/\s*)?(?:frame\s+)?schedule|schedule\s+of\s+doors|opening\s+schedule|doors?\s+schedule|window\s+schedule|schedule\s+of\s+windows|windows?\s+schedule/i', $blob) === 1) {
            $kinds[] = 'door_schedule';
        }

        if (preg_match('/frame\s+schedule/i', $blob) === 1) {
            $kinds[] = 'frame_schedule';
        }

        if (preg_match('/hardware\s+schedule/i', $blob) === 1) {
            $kinds[] = 'hardware_schedule';
        }

        if (preg_match('/\blegend\b/i', $blob) === 1) {
            $kinds[] = 'legend';
        }

        if (preg_match('/\b(specification|section\s+08\s*\d{2}\s*\d{2})\b/i', $blob) === 1) {
            $kinds[] = 'specification';
        }

        if (preg_match('/\baddend(?:um|a)\b/i', $blob) === 1) {
            $kinds[] = 'addendum';
        }

        if (preg_match('/\b(detail|elevation|floor plan)\b/i', $blob) === 1) {
            $kinds[] = 'drawing_detail';
        }

        return [
            'drawing_number' => $this->labeled($blob, '/(?:drawing|sheet)\s*(?:no\.?|number|#)?\s*[:\-]?\s*([A-Z]{1,3}\s*-?\s*\d{1,4}(?:\.\d+)?)/i'),
            'sheet_title' => $this->labeled($blob, '/(?:sheet\s*title|title)\s*[:\-]\s*([^\n]{3,80})/i'),
            'revision_label' => $this->revision($blob),
            'project_name' => $this->labeled($blob, '/(?:project(?:\s*name)?)\s*[:\-]\s*([^\n]{3,120})/i'),
            'kinds' => array_values(array_unique($kinds)),
        ];
    }

    private function labeled(string $blob, string $pattern): ?string
    {
        if (preg_match($pattern, $blob, $match) !== 1) {
            return null;
        }

        $value = trim($match[1]);

        return $value === '' ? null : mb_substr($value, 0, 255);
    }

    private function revision(string $blob): ?string
    {
        if (preg_match('/(?:rev(?:ision)?(?:\s*date)?)\s*[:\-]?\s*([A-Z0-9][A-Z0-9 .\/-]{0,30})/i', $blob, $match) !== 1) {
            return null;
        }

        $value = trim($match[1]);

        return $value === '' ? null : mb_substr($value, 0, 100);
    }
}
