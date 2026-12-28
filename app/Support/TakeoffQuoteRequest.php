<?php

namespace App\Support;

use App\Models\Takeoff;
use App\Models\TakeoffOpening;
use App\Models\User;

class TakeoffQuoteRequest
{
    /**
     * @return array{subject: string, body: string}
     */
    public static function draft(Takeoff $takeoff, User $user): array
    {
        $takeoff->loadMissing(['project:id,name,project_number', 'openings']);
        $project = trim(((filled($takeoff->project?->project_number) ? $takeoff->project->project_number.' — ' : '').($takeoff->project?->name ?? '')));
        $title = $project !== '' ? $project : $takeoff->title;

        return [
            'subject' => 'Quote request for '.$title,
            'body' => self::body($takeoff, $user, $title),
        ];
    }

    private static function body(Takeoff $takeoff, User $user, string $title): string
    {
        $rows = $takeoff->openings
            ->filter(fn (TakeoffOpening $opening): bool => ! in_array($opening->disposition, ['excluded', 'not_applicable'], true))
            ->map(function (TakeoffOpening $opening): string {
                $details = array_filter([
                    $opening->handing,
                    $opening->frame_type,
                    $opening->product_category,
                    $opening->hardware_set,
                ]);

                return '<tr>'
                    .'<td>'.e($opening->label()).'</td>'
                    .'<td>'.e(ucfirst((string) $opening->opening_type)).'</td>'
                    .'<td>'.e(rtrim(rtrim((string) $opening->quantity, '0'), '.')).'</td>'
                    .'<td>'.e(self::size($opening) ?? '').'</td>'
                    .'<td>'.e((string) ($opening->location ?? '')).'</td>'
                    .'<td>'.e(implode(', ', $details)).'</td>'
                    .'</tr>';
            })
            ->implode('');

        $table = $rows === ''
            ? '<p>This takeoff has no openings to price yet.</p>'
            : '<table><thead><tr><th>No.</th><th>Type</th><th>Qty</th><th>Size</th><th>Location</th><th>Details</th></tr></thead><tbody>'.$rows.'</tbody></table>';

        return '<p>Hello,</p>'
            .'<p>Please price the openings below for <strong>'.e($title).'</strong>.</p>'
            .$table
            .'<p>Please reply with your unit price, lead time, and any exclusions.</p>'
            .'<p>Thank you,<br>'.e($user->name).'</p>';
    }

    private static function size(TakeoffOpening $opening): ?string
    {
        if ($opening->width === null && $opening->height === null) {
            return null;
        }

        $parts = array_filter([
            self::measure($opening->width),
            self::measure($opening->height),
        ]);

        return implode(' x ', $parts).' '.$opening->dimension_unit;
    }

    private static function measure(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $text = rtrim(rtrim((string) $value, '0'), '.');

        return $text === '' ? '0' : $text;
    }
}
