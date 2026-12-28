<?php

namespace App\Support;

class AddendumKeywords
{
    /**
     * Preset words for an addendum scan, grouped the way a door specification is read.
     *
     * @return list<array{label: string, words: list<string>}>
     */
    public static function groups(): array
    {
        return [
            [
                'label' => 'Divisions & Spec Sections',
                'words' => ['Division 08', '08 13', '08 14', '08 33', '08 71', '08 91'],
            ],
            [
                'label' => 'Schedules & Hardware',
                'words' => ['door schedule', 'opening schedule', 'frame schedule', 'hardware sets', 'door hardware', 'thresholds'],
            ],
            [
                'label' => 'Materials & Abbreviations',
                'words' => ['hollow metal', 'HM', 'stainless steel', 'SST', 'FR', 'STC', 'OH'],
            ],
            [
                'label' => 'Special Doors & Openings',
                'words' => ['blast resistant', 'ballistic', 'bullet resistant', 'SCIF', 'acoustic', 'fire-rated', 'overhead door', 'coiling door', 'sectional door', 'access panels', 'louvers', 'glazing'],
            ],
            [
                'label' => 'Bid, Pricing & Revision Terms',
                'words' => ['alternate', 'unit price', 'substitution', 'RFI', 'revised drawing', 'bid date', 'deadline'],
            ],
        ];
    }

    /**
     * Words selected on a new scan, and the saved set until a person changes it.
     *
     * @return list<string>
     */
    public static function defaults(): array
    {
        return [
            'Division 08',
            'door schedule',
            'opening schedule',
            'frame schedule',
            'hardware sets',
            'hollow metal',
            'blast resistant',
            'bullet resistant',
            'SCIF',
            'fire-rated',
            'louvers',
            'glazing',
            'bid date',
            'deadline',
        ];
    }
}
