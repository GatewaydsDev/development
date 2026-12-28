<?php

namespace App\Support;

class AiOutputSanitizer
{
    public function clean(string $text): string
    {
        $text = str_replace("\0", '', $text);
        $text = preg_replace('/<\s*script\b[^>]*>.*?<\s*\/\s*script\s*>/is', '', $text) ?? $text;
        $text = preg_replace('/<\s*\/?\s*script\b[^>]*>/i', '', $text) ?? $text;
        $text = preg_replace('/\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $text) ?? $text;
        $text = preg_replace('/javascript\s*:/i', '', $text) ?? $text;
        $text = preg_replace('/data\s*:\s*text\/html/i', '', $text) ?? $text;

        return trim($text);
    }
}
