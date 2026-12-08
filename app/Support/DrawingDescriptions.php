<?php

namespace App\Support;

class DrawingDescriptions
{
    /**
     * Labels used on door schedules, elevations, and details.
     *
     * @return list<string>
     */
    public static function doors(): array
    {
        return [
            'door types',
            'louvers',
            'frame types',
            'single doors',
            'jamb',
            'head',
            'sill',
            'frame',
            'door schedule',
            'door elevation',
            'door detail',
            'pair of doors',
            'double doors',
            'active leaf',
            'inactive leaf',
            'hollow metal door',
            'wood door',
            'aluminum door',
            'flush door',
            'stile and rail',
            'dutch door',
            'sliding door',
            'pocket door',
            'fire door',
            'vision lite',
            'borrowed lite',
            'narrow lite',
            'half glass',
            'full glass',
            'frame elevation',
            'frame detail',
            'hollow metal frame',
            'welded frame',
            'knock down frame',
            'cased opening',
            'sidelight',
            'transom',
            'hinge jamb',
            'strike jamb',
            'frame head',
            'threshold',
            'astragal',
            'closer',
            'hinge',
            'lockset',
            'panic device',
            'kick plate',
            'weatherstrip',
            'door sweep',
            'undercut',
            'handing',
            'door',
        ];
    }

    /**
     * Labels used on window schedules, elevations, and details.
     *
     * @return list<string>
     */
    public static function windows(): array
    {
        return [
            'window types',
            'window schedule',
            'window elevation',
            'window detail',
            'window frame',
            'sash',
            'casement',
            'awning',
            'hopper',
            'double hung',
            'single hung',
            'sliding window',
            'fixed window',
            'storefront',
            'curtain wall',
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
            'window',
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
            'window types' => ['window type'],
            'insulated glass' => ['insulating glass'],
            'double hung' => ['double-hung'],
            'single hung' => ['single-hung'],
            'curtain wall' => ['curtainwall'],
            'window' => ['windows'],
            'door' => ['doors'],
        ];
    }
}
