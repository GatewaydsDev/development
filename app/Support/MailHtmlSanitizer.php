<?php

namespace App\Support;

class MailHtmlSanitizer
{
    public static function sanitize(string $html, bool $loadExternalImages = false): string
    {
        $html = preg_replace('#<(script|style|iframe|object|embed|form)\b[^>]*>.*?</\1>#is', '', $html) ?? $html;
        $html = preg_replace('#<(script|style|iframe|object|embed|form)\b[^>]*/?>#is', '', $html) ?? $html;
        $html = preg_replace('/\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html) ?? $html;
        $html = preg_replace('/(href|src)\s*=\s*("|\')\s*javascript:[^"\']*\2/i', '$1=$2#$2', $html) ?? $html;

        if ($loadExternalImages) {
            return $html;
        }

        return preg_replace_callback('/<img\b([^>]*)>/i', function (array $match): string {
            $attrs = $match[1];

            if (preg_match('/\ssrc\s*=\s*("|\')(https?:\/\/[^"\']+)\1/i', $attrs, $src) !== 1) {
                return $match[0];
            }

            $blocked = preg_replace('/\ssrc\s*=\s*("|\')(https?:\/\/[^"\']+)\1/i', ' data-blocked-src=$1$2$1 src=$1$1', $attrs) ?? $attrs;

            return '<img'.$blocked.' alt="">';
        }, $html) ?? $html;
    }

    public static function hasBlockedImages(string $html): bool
    {
        return str_contains($html, 'data-blocked-src=');
    }
}
