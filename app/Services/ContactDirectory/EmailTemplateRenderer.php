<?php

namespace App\Services\ContactDirectory;

use App\Models\Company;
use App\Support\IntroductionEmailLayout;
use App\Models\ContactDirectory\EmailTemplate;
use App\Models\User;
use InvalidArgumentException;

class EmailTemplateRenderer
{
    /**
     * Render a template subject and body with an explicit placeholder allowlist.
     *
     * Only tokens listed in EmailTemplate::PLACEHOLDERS are replaced. Any other
     * text, including unrecognized tokens and code-like syntax, is left as-is,
     * so no template content is ever evaluated as code.
     */
    public function render(EmailTemplate $template, array $values): array
    {
        $allowed = array_keys(EmailTemplate::placeholders());

        $subject = $template->subject;
        $body = $template->body;

        foreach ($allowed as $key) {
            $value = $values[$key] ?? null;
            $token = '{{' . $key . '}}';

            if ($value === null || trim((string) $value) === '') {
                // The signature is optional: the mailbox adds the user's own one.
                if ($key === 'user_email_signature') {
                    $subject = str_replace($token, '', $subject);
                    $body = str_replace($token, '', $body);
                }

                continue;
            }

            // Values are plain text everywhere except the signature, which is saved HTML.
            $bodyValue = $key === 'user_email_signature' ? (string) $value : e((string) $value);

            $subject = str_replace($token, (string) $value, $subject);
            $body = str_replace($token, $bodyValue, $body);
        }

        $body = $this->tidyContactLines($body);

        return [
            'subject' => $subject,
            'body' => $body,
            'unresolved' => $this->unresolvedPlaceholders($subject, $body, $values),
        ];
    }

    /**
     * Drop signature lines that are empty after the sender or company details are filled in.
     */
    private function tidyContactLines(string $html): string
    {
        $html = preg_replace_callback('/<p>(.*?)<\/p>/is', function (array $match): string {
            $inner = $match[1];
            $text = trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />'], ' ', $inner))));
            $cleaned = trim($text, " \t\n\r\0\x0B|·");

            if ($cleaned === '') {
                return '';
            }

            if ($cleaned === $text) {
                return $match[0];
            }

            $formatted = preg_replace('/<strong>\s*<\/strong>/i', '', $inner) ?? $inner;
            $formatted = preg_replace('/^\s*(?:\|\s*|·\s*)+|(?:\s*\|\s*|\s*·\s*)+$/u', '', $formatted) ?? $formatted;
            $formatted = trim($formatted);

            return $formatted === '' ? '' : '<p>'.$formatted.'</p>';
        }, $html) ?? $html;

        return $html;
    }

    /**
     * Templates written before the rich editor are plain text; show them as HTML paragraphs.
     */
    public function toHtml(string $body): string
    {
        if ($body === strip_tags($body)) {
            return nl2br(e($body));
        }

        return $body;
    }

    /**
     * Remove active content from template HTML before it is stored or sent.
     */
    public function sanitize(string $html): string
    {
        $html = preg_replace('#<(script|style|iframe|object|embed)\b[^>]*>.*?</\1>#is', '', $html) ?? $html;
        $html = preg_replace('#<(script|style|iframe|object|embed)\b[^>]*/?>#is', '', $html) ?? $html;
        $html = preg_replace('/\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html) ?? $html;

        return preg_replace('/(href|src)\s*=\s*("|\')\s*javascript:[^"\']*\2/i', '$1=$2#$2', $html) ?? $html;
    }

    /**
     * Return placeholder keys still present after rendering.
     *
     * @return list<string>
     */
    public function unresolvedPlaceholders(string $subject, string $body, array $values): array
    {
        $allowed = array_keys(EmailTemplate::placeholders());
        $unresolved = [];

        $text = $subject . "\n" . $body;

        foreach ($allowed as $key) {
            $token = '{{' . $key . '}}';

            if ($key !== 'user_email_signature' && str_contains($text, $token) && (empty($values[$key]) || trim((string) $values[$key]) === '')) {
                $unresolved[] = $key;
            }
        }

        return $unresolved;
    }

    /**
     * Placeholder values known from the sender alone.
     *
     * @return array<string, string>
     */
    public function senderValues(User $user): array
    {
        $user->loadMissing(['phones', 'emails']);
        $company = Company::query()
            ->where('is_active', true)
            ->latest('id')
            ->first(['name', 'legal_name', 'email', 'phone_number', 'address_line_1', 'address_line_2', 'city', 'state', 'postal_code', 'website_url']);
        $legal = trim((string) ($company?->legal_name ?? ''));
        $name = trim((string) ($company?->name ?? ''));
        $cityLine = collect([$company?->city, $company?->state])->map(fn (mixed $part): string => trim((string) $part))->filter()->implode(', ');
        $postal = trim((string) ($company?->postal_code ?? ''));

        return [
            'current_user_name' => $user->name,
            'user_title' => trim((string) ($user->profile_title ?: $user->job_title)),
            'user_email' => trim((string) ($user->emails->first()?->email ?: $user->email)),
            'user_phone' => trim((string) ($user->phones->first()?->phone ?? '')),
            'user_email_signature' => (string) ($user->mail_signature ?? ''),
            'company_name' => $legal !== '' ? $legal : ($name !== '' ? $name : 'Gateway Door Systems LLC'),
            'company_email' => trim((string) ($company?->email ?? '')),
            'company_phone' => trim((string) ($company?->phone_number ?? '')),
            'company_website' => trim((string) ($company?->website_url ?? '')),
            'company_address' => collect([
                $company?->address_line_1,
                $company?->address_line_2,
                trim($cityLine.($postal !== '' ? ' '.$postal : '')),
            ])->map(fn (mixed $part): string => trim((string) $part))->filter()->implode(', '),
        ];
    }

    /**
     * Templates the user may send, filled in with everything known about the sender and context.
     *
     * @param  array<string, string|null>  $context
     * @return list<array<string, mixed>>
     */
    public function availableFor(User $user, array $context = [], ?string $includeUuid = null): array
    {
        $values = [...$context, ...$this->senderValues($user)];

        $templates = EmailTemplate::query()
            ->availableTo($user)
            ->where(function ($query) use ($user): void {
                $query->whereIn('visibility', ['organization', 'contact_email'])
                    ->orWhere('owner_id', $user->id);
            })
            ->orderBy('name')
            ->get();

        if (is_string($includeUuid) && $includeUuid !== '' && $templates->doesntContain(fn (EmailTemplate $template): bool => $template->uuid === $includeUuid)) {
            $requested = EmailTemplate::query()->availableTo($user)->where('uuid', $includeUuid)->first();

            if ($requested instanceof EmailTemplate) {
                $templates->push($requested);
            }
        }

        return $templates
            ->map(function (EmailTemplate $template) use ($values): array {
                $rendered = $this->render($template, $values);
                $body = IntroductionEmailLayout::withoutIntroductionSentPlaceholder($this->toHtml($rendered['body']));

                return [
                    'uuid' => $template->uuid,
                    'name' => $template->name,
                    'category' => $template->category,
                    'subject' => $rendered['subject'],
                    'body' => $body,
                    'unresolved' => $rendered['unresolved'],
                ];
            })
            ->all();
    }

    /**
     * Placeholder keys still left in text about to be sent.
     *
     * @return list<string>
     */
    public function leftoverPlaceholders(string $text): array
    {
        return collect(array_keys(EmailTemplate::placeholders()))
            ->filter(fn (string $key): bool => $key !== 'user_email_signature' && str_contains($text, '{{'.$key.'}}'))
            ->values()
            ->all();
    }

    public function previewValues(User $actor, array $context = []): array
    {
        return [
            'contact_first_name' => $context['contact_first_name'] ?? 'Sam',
            'company_name' => $context['company_name'] ?? 'Acme Supply',
            'inquiry_title' => $context['inquiry_title'] ?? 'Steel door frames',
            'price_request_title' => $context['price_request_title'] ?? 'Main entrance hardware',
            'project_name' => $context['project_name'] ?? 'Riverside Tower',
            'response_due_date' => $context['response_due_date'] ?? now()->addDays(5)->format('M j, Y'),
            'current_user_name' => $actor->name,
            'user_title' => $context['user_title'] ?? trim((string) ($actor->profile_title ?: $actor->job_title)),
            'user_email' => $context['user_email'] ?? (string) $actor->email,
            'user_phone' => $context['user_phone'] ?? '',
            'company_address' => $context['company_address'] ?? '',
            'company_website' => $context['company_website'] ?? '',
            'user_email_signature' => $context['user_email_signature'] ?? '',
        ];
    }
}
