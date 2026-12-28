<?php

namespace App\Support;

class AiSecretScanner
{
    /**
     * @return string|null Rule name when the text looks like a secret. The matched text is not returned.
     */
    public function detect(string $text): ?string
    {
        $rules = [
            'private_key' => '/-----BEGIN [A-Z ]*PRIVATE KEY-----/',
            'aws_access_key' => '/\bAKIA[0-9A-Z]{16}\b/',
            'github_token' => '/\bgh[pousr]_[A-Za-z0-9]{20,}\b/',
            'slack_token' => '/\bxox[baprs]-[A-Za-z0-9-]{10,}\b/',
            'provider_key' => '/\bsk-[A-Za-z0-9]{20,}\b/',
            'bearer_token' => '/\bbearer\s+[A-Za-z0-9\-._~+\/=]{20,}/i',
            'assigned_secret' => '/\b(?:password|passwd|secret|api[_-]?key|token)\b\s*[:=]\s*\S{6,}/i',
            'ssn' => '/\b\d{3}-\d{2}-\d{4}\b/',
        ];

        foreach ($rules as $name => $pattern) {
            if (preg_match($pattern, $text) === 1) {
                return $name;
            }
        }

        if (preg_match_all('/\b[A-Za-z0-9+\/=_\-]{28,}\b/', $text, $tokens) > 0) {
            foreach ($tokens[0] as $token) {
                if ($this->entropy($token) >= 4.2) {
                    return 'high_entropy';
                }
            }
        }

        return null;
    }

    private function entropy(string $value): float
    {
        $length = strlen($value);

        if ($length === 0) {
            return 0.0;
        }

        $counts = count_chars($value, 1);
        $entropy = 0.0;

        foreach ($counts as $count) {
            $probability = $count / $length;
            $entropy -= $probability * log($probability, 2);
        }

        return $entropy;
    }
}
