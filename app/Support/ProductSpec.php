<?php

namespace App\Support;

class ProductSpec
{
    /**
     * @var array<string, string>
     */
    private const FRACTIONS = [
        '½' => '1/2',
        '⅓' => '1/3',
        '⅔' => '2/3',
        '¼' => '1/4',
        '¾' => '3/4',
        '⅕' => '1/5',
        '⅖' => '2/5',
        '⅗' => '3/5',
        '⅘' => '4/5',
        '⅙' => '1/6',
        '⅚' => '5/6',
        '⅛' => '1/8',
        '⅜' => '3/8',
        '⅝' => '5/8',
        '⅞' => '7/8',
    ];

    public static function stc(mixed $value): ?string
    {
        $text = trim((string) $value);

        if ($text === '' || preg_match('/\d+/', $text, $match) !== 1) {
            return null;
        }

        return 'STC '.$match[0];
    }

    public static function thickness(mixed $value): ?string
    {
        $text = trim((string) $value);

        if ($text === '') {
            return null;
        }

        $fraction = implode('', array_keys(self::FRACTIONS));
        $text = preg_replace_callback(
            '/(\d)?(['.$fraction.'])/u',
            function (array $match): string {
                $plain = self::FRACTIONS[$match[2]];

                return ($match[1] !== '' ? $match[1].' ' : '').$plain;
            },
            $text,
        ) ?? $text;

        $text = str_replace(['″', '”', '“', '′', '’'], '"', $text);
        $text = preg_replace('/\s*(?:inches|inch|in\.?)\s*$/iu', '"', $text) ?? $text;
        $text = preg_replace('/(\d)\s*-\s*(\d+\/\d+)/', '$1 $2', $text) ?? $text;
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\s+"/u', '"', $text) ?? $text;
        $text = trim($text);

        if ($text !== '' && preg_match('/\d/', $text) === 1 && ! str_ends_with($text, '"')) {
            $text .= '"';
        }

        return $text === '' ? null : $text;
    }
}
