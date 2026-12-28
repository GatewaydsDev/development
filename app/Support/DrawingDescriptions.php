<?php

namespace App\Support;

class DrawingDescriptions
{
    /**
     * Door and window words, split so a scan can target normal doors, special doors, or the parts.
     *
     * @return list<array{label: string, words: list<string>}>
     */
    public static function groups(): array
    {
        return [
            ['label' => 'Normal doors', 'words' => self::normalDoors()],
            ['label' => 'Special doors', 'words' => self::specialDoors()],
            ['label' => 'Door parts', 'words' => self::doorParts()],
            ['label' => 'Windows', 'words' => self::windows()],
            ['label' => 'Window parts', 'words' => self::windowParts()],
        ];
    }

    /**
     * @return list<string>
     */
    public static function normalDoors(): array
    {
        return [
            'door',
            'door types',
            'single doors',
            'pair of doors',
            'double doors',
            'hollow metal door',
            'wood door',
            'aluminum door',
            'flush door',
            'stile and rail',
            'active leaf',
            'inactive leaf',
            'door schedule',
        ];
    }

    /**
     * @return list<string>
     */
    public static function specialDoors(): array
    {
        return [
            'bullet resistant door',
            'blast resistant door',
            'acoustic door',
            'radio frequency door',
            'forced entry door',
            'SCIF door',
            'fire door',
            'dutch door',
            'sliding door',
            'pocket door',
            'overhead door',
            'coiling door',
            'accordion door',
            'bi-fold door',
            'access door',
            'lead-lined door',
            'storm door',
            'automatic door',
            'all glass door',
            'detention door',
            'cold storage door',
            'balanced door',
        ];
    }

    /**
     * @return list<string>
     */
    public static function doorParts(): array
    {
        return [
            'louvers',
            'frame',
            'frame types',
            'jamb',
            'head',
            'sill',
            'vision lite',
            'borrowed lite',
            'narrow lite',
            'half glass',
            'full glass',
            'hollow metal frame',
            'welded frame',
            'knock down frame',
            'cased opening',
            'sidelight',
            'transom',
            'hinge jamb',
            'strike jamb',
            'threshold',
            'astragal',
            'closer',
            'hinge',
            'continuous hinge',
            'lockset',
            'panic device',
            'flush bolt',
            'coordinator',
            'kick plate',
            'weatherstrip',
            'door sweep',
            'undercut',
            'handing',
            'door elevation',
            'door detail',
            'frame elevation',
            'frame detail',
        ];
    }

    /**
     * @return list<string>
     */
    public static function windows(): array
    {
        return [
            'window',
            'window types',
            'window schedule',
            'casement',
            'awning',
            'hopper',
            'double hung',
            'single hung',
            'sliding window',
            'fixed window',
            'projected window',
            'pivot window',
            'storefront',
            'curtain wall',
        ];
    }

    /**
     * @return list<string>
     */
    public static function windowParts(): array
    {
        return [
            'window frame',
            'sash',
            'mullion',
            'muntin',
            'glazing',
            'insulated glass',
            'head receptor',
            'jamb receptor',
            'sill receptor',
            'subsill',
            'sill pan',
            'stool',
            'window head',
            'window jamb',
            'window sill',
            'thermal break',
            'meeting rail',
            'screen',
            'spandrel',
            'panning',
            'snap trim',
            'window elevation',
            'window detail',
        ];
    }

    /**
     * Drawing names that should count as the same description.
     *
     * @return array<string, list<string>>
     */
    public static function equivalents(): array
    {
        return [
            'door types' => ['door type'],
            'louvers' => ['louver', 'louvre', 'louvres', 'door louver'],
            'frame types' => ['frame type'],
            'single doors' => ['single door'],
            'jamb' => ['jambs', 'hinge jamb', 'strike jamb'],
            'head' => ['heads', 'frame head'],
            'sill' => ['sills', 'frame sill'],
            'frame' => ['frames'],
            'double doors' => ['double door', 'pair of doors'],
            'hollow metal door' => ['hm door'],
            'hollow metal frame' => ['hm frame'],
            'knock down frame' => ['kd frame', 'knockdown frame'],
            'vision lite' => ['vision light'],
            'borrowed lite' => ['borrowed light'],
            'narrow lite' => ['narrow light'],
            'weatherstrip' => ['weather strip', 'weatherstripping'],
            'panic device' => ['exit device', 'panic hardware'],
            'stile and rail' => ['stile & rail'],
            'bi-fold door' => ['bifold door', 'bi fold door'],
            'coiling door' => ['rolling door', 'roll-up door', 'rollup door'],
            'overhead door' => ['sectional door'],
            'all glass door' => ['all-glass door'],
            'bullet resistant door' => ['bulletproof door', 'bullet proof door', 'bullet-resistant door', 'ballistic door'],
            'blast resistant door' => ['blast door', 'blast-resistant door', 'pressure door'],
            'acoustic door' => ['acoustical door', 'STC door', 'sound control door'],
            'radio frequency door' => ['RF door', 'EMI door', 'TEMPEST door', 'shielded door'],
            'forced entry door' => ['forced-entry door'],
            'SCIF door' => ['SCIF'],
            'lead-lined door' => ['lead lined door'],
            'continuous hinge' => ['continuous geared hinge'],
            'window types' => ['window type'],
            'insulated glass' => ['insulating glass'],
            'double hung' => ['double-hung'],
            'single hung' => ['single-hung'],
            'curtain wall' => ['curtainwall'],
            'window' => ['windows'],
            'door' => ['doors'],
        ];
    }

    /**
     * Catalog words that appear in a lead's notes, subject, or message.
     *
     * @return list<string>
     */
    public static function mentionedIn(string $text): array
    {
        $haystack = mb_strtolower($text);
        $found = [];

        foreach (self::groups() as $group) {
            foreach ($group['words'] as $word) {
                $aliases = array_merge([$word], self::equivalents()[$word] ?? []);

                foreach ($aliases as $alias) {
                    if (self::containsTerm($haystack, $alias)) {
                        $found[] = $word;
                        break;
                    }
                }
            }
        }

        return $found;
    }

    private static function containsTerm(string $haystack, string $term): bool
    {
        $term = mb_strtolower(trim($term));

        if ($term === '' || mb_strlen($term) < 3) {
            return false;
        }

        $pattern = '/(?<![a-z0-9])'.preg_quote($term, '/').'s?(?![a-z0-9])/iu';

        return preg_match($pattern, $haystack) === 1;
    }
}
