<?php

namespace App\Services\ContactDirectory;

use App\Exceptions\AiDraftException;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class EmailTemplateAiBuilder
{
    public function __construct(private EmailTemplateRenderer $renderer) {}

    /**
     * @return array{name: string, category: string, subject: string, body: string, sections: list<array<string, mixed>>, fallback: bool}
     */
    public function build(User $user, string $prompt, string $mode, string $chip = ''): array
    {
        $brand = $this->renderer->brandPayload();
        $starter = $this->starter($chip !== '' ? $chip : $this->chipFromPrompt($prompt), $brand);

        $chipLabels = [
            'Supplier Quote Request (RFQ)',
            'Bid Follow-Up',
            'Client Introduction',
            'Project Schedule Update',
            'Add Company Info & NDA Footer',
        ];

        if (trim($prompt) === '' || ($chip !== '' && in_array(trim($prompt), $chipLabels, true))) {
            return [
                ...$starter,
                'fallback' => true,
                'body' => $this->renderer->sanitize((string) $starter['body']),
            ];
        }

        try {
            $generated = $this->fromModel(mb_substr(trim($prompt), 0, 500), $mode, $brand);
        } catch (AiDraftException) {
            $generated = null;
        }

        $payload = $generated ?? $starter;
        $payload['fallback'] = $generated === null;
        $payload['body'] = $this->renderer->sanitize((string) $payload['body']);

        return $payload;
    }

    /**
     * @param  array<string, string>  $brand
     * @return array{name: string, category: string, subject: string, body: string, sections: list<array<string, mixed>>}|null
     */
    private function fromModel(string $prompt, string $mode, array $brand): ?array
    {
        $baseUrl = rtrim((string) config('services.ai.base_url'), '/');
        $model = trim((string) config('services.ai.model'));

        if ($baseUrl === '' || $model === '') {
            return null;
        }

        $tokens = '{{contact_first_name}}, {{company_name}}, {{project_name}}, {{project_number}}, {{rfq_number}}, {{price_request_title}}, {{response_due_date}}, {{current_user_name}}';

        $request = Http::connectTimeout(8)->timeout(25)->acceptJson();
        $key = trim((string) config('services.ai.key'));

        if ($key !== '') {
            $request = $request->withToken($key);
        }

        try {
            $response = $request->post($baseUrl.'/chat/completions', [
                'model' => $model,
                'temperature' => 0.3,
                'stream' => false,
                'max_tokens' => 900,
                'messages' => [
                    ['role' => 'system', 'content' => $this->instructions($mode, $tokens)],
                    ['role' => 'user', 'content' => $this->userPrompt($prompt, $brand)],
                ],
            ]);
        } catch (ConnectionException) {
            throw new AiDraftException('The AI service could not be reached.', 502);
        }

        if ($response->failed()) {
            throw new AiDraftException('The AI service rejected the template request.', 502);
        }

        $decoded = $this->decode($this->messageText($response->json('choices.0.message.content')));

        if ($decoded === null) {
            return null;
        }

        return $this->normalize($decoded, $brand, $mode);
    }

    private function instructions(string $mode, string $tokens): string
    {
        $scope = $mode === 'section'
            ? 'Return one email section only.'
            : 'Return a full email template with subject and sections.';

        return implode(' ', [
            'You build email templates for a commercial door contractor.',
            $scope,
            'Reply with JSON only, no Markdown.',
            'JSON keys: name, category, subject, sections.',
            'Each section has type, heading, body, leftTitle, leftBody, rightTitle, rightBody, buttonLabel, buttonUrl.',
            'Allowed types: header, company, text, columns, fields, cta, footer.',
            'Use these merge tokens exactly where a live value belongs: '.$tokens.'.',
            'Do not invent prices, dates, license numbers, or CAGE codes.',
            'Keep body HTML limited to p, br, strong, em, and a tags.',
        ]);
    }

    /**
     * @param  array<string, string>  $brand
     */
    private function userPrompt(string $prompt, array $brand): string
    {
        return implode("\n", [
            'Request: '.$prompt,
            'Company name: '.$brand['name'],
            'Company address: '.$brand['address'],
            'Company phone: '.$brand['phone'],
            'Company email: '.$brand['email'],
            'Company website: '.$brand['website'],
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decode(string $text): ?array
    {
        $text = trim($text);
        $text = preg_replace('/^```(?:json)?|```$/m', '', $text) ?? $text;
        $decoded = json_decode(trim($text), true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param  array<string, mixed>  $decoded
     * @param  array<string, string>  $brand
     * @return array{name: string, category: string, subject: string, body: string, sections: list<array<string, mixed>>}
     */
    private function normalize(array $decoded, array $brand, string $mode): array
    {
        $allowed = ['header', 'company', 'text', 'columns', 'fields', 'cta', 'footer'];
        $sections = [];

        foreach (($decoded['sections'] ?? []) as $index => $section) {
            if (! is_array($section)) {
                continue;
            }

            $type = in_array(($section['type'] ?? ''), $allowed, true) ? (string) $section['type'] : 'text';
            $sections[] = $this->section($type, $section, $brand, $index);
        }

        if ($sections === []) {
            $sections[] = $this->section('text', [
                'body' => '<p>'.e(trim(strip_tags((string) ($decoded['body'] ?? $decoded['subject'] ?? 'Hello {{contact_first_name}},')))).'</p>',
            ], $brand, 0);
        }

        if ($mode === 'section') {
            $sections = [end($sections) ?: $sections[0]];
        } else {
            $sections = $this->withBrandLayout($sections, $brand);
        }

        return [
            'name' => mb_substr(trim((string) ($decoded['name'] ?? 'AI template')), 0, 255),
            'category' => mb_substr(trim((string) ($decoded['category'] ?? 'General')), 0, 255),
            'subject' => mb_substr(trim((string) ($decoded['subject'] ?? '{{company_name}}')), 0, 255),
            'sections' => $sections,
            'body' => $this->renderSections($sections),
        ];
    }

    /**
     * @param  array<string, mixed>  $section
     * @param  array<string, string>  $brand
     * @return array<string, mixed>
     */
    private function section(string $type, array $section, array $brand, int $index): array
    {
        return [
            'id' => 'ai_'.$index.'_'.substr(sha1((string) json_encode($section)), 0, 8),
            'type' => $type,
            'style' => [
                'backgroundColor' => $type === 'header' ? '#047857' : ($type === 'footer' ? '#f8fafc' : '#ffffff'),
                'backgroundImage' => '',
                'padding' => $type === 'footer' ? 'compact' : 'normal',
                'rounded' => false,
                'bordered' => false,
                'align' => $type === 'cta' ? 'center' : 'left',
                'textColor' => $type === 'header' ? '#ffffff' : '#111827',
            ],
            'heading' => mb_substr(trim((string) ($section['heading'] ?? '')), 0, 255),
            'body' => $this->safeHtml((string) ($section['body'] ?? '')),
            'leftTitle' => mb_substr(trim((string) ($section['leftTitle'] ?? 'Project')), 0, 120),
            'leftBody' => $this->safeHtml((string) ($section['leftBody'] ?? '{{project_name}}')),
            'rightTitle' => mb_substr(trim((string) ($section['rightTitle'] ?? 'Due date')), 0, 120),
            'rightBody' => $this->safeHtml((string) ($section['rightBody'] ?? '{{response_due_date}}')),
            'buttonLabel' => mb_substr(trim((string) ($section['buttonLabel'] ?? 'View details')), 0, 80),
            'buttonUrl' => mb_substr(trim((string) ($section['buttonUrl'] ?? '{{company_website}}')), 0, 255),
            'buttonColor' => '#047857',
            'logoUrl' => $brand['logo_url'],
            'fields' => [
                ['key' => 'project_name', 'label' => 'Project'],
                ['key' => 'rfq_number', 'label' => 'RFQ number'],
                ['key' => 'response_due_date', 'label' => 'Response due date'],
            ],
        ];
    }

    private function safeHtml(string $html): string
    {
        $html = trim($html);

        if ($html === '') {
            return '';
        }

        if ($html === strip_tags($html)) {
            return '<p>'.e($html).'</p>';
        }

        return strip_tags($html, '<p><br><strong><em><a>');
    }

    /**
     * @param  list<array<string, mixed>>  $sections
     */
    public function renderSections(array $sections): string
    {
        $inner = '';

        foreach ($sections as $section) {
            $inner .= $this->renderSection($section);
        }

        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:collapse;background-color:#f3f4f6;"><tr><td align="center" style="padding:16px;"><table role="presentation" width="640" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:640px;border-collapse:collapse;background-color:#ffffff;"><tr><td>'.$inner.'</td></tr></table></td></tr></table>';
    }

    /**
     * @param  array<string, mixed>  $section
     */
    private function renderSection(array $section): string
    {
        $marker = rawurlencode((string) json_encode($section));
        $style = is_array($section['style'] ?? null) ? $section['style'] : [];
        $background = e((string) ($style['backgroundColor'] ?? '#ffffff'));
        $image = trim((string) ($style['backgroundImage'] ?? ''));
        $color = e((string) ($style['textColor'] ?? '#111827'));
        $align = e((string) ($style['align'] ?? 'left'));
        $padding = match ((string) ($style['padding'] ?? 'normal')) {
            'compact' => '12px 16px',
            'spacious' => '32px 28px',
            default => '20px 24px',
        };
        $radius = ! empty($style['rounded']) ? '12px' : '0';
        $border = ! empty($style['bordered']) ? '1px solid #d1d5db' : '0';
        $fill = $image !== ''
            ? 'background-color:'.$background.';background-image:url(\''.e($image).'\');background-repeat:no-repeat;background-size:cover;background-position:center;'
            : 'background-color:'.$background.';';
        $heading = trim((string) ($section['heading'] ?? ''));
        $inner = $heading !== '' ? '<p style="margin:0 0 8px 0;font-size:20px;font-weight:bold;color:'.$color.';">'.$heading.'</p>' : '';
        $inner .= (string) ($section['body'] ?? '');

        if (($section['type'] ?? '') === 'header' && trim((string) ($section['logoUrl'] ?? '')) !== '') {
            $inner = '<img src="'.e((string) $section['logoUrl']).'" alt="" width="160" style="display:block;width:160px;max-width:100%;height:auto;border:0;margin:0 0 12px 0;">'.$inner;
        }

        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" data-gw-section="'.$marker.'" style="width:100%;border-collapse:collapse;margin:0 0 12px 0;"><tr><td style="'.$fill.'padding:'.$padding.';text-align:'.$align.';color:'.$color.';border:'.$border.';border-radius:'.$radius.';font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;">'.$inner.'</td></tr></table>';
    }

    /**
     * @param  array<string, string>  $brand
     * @return array{name: string, category: string, subject: string, body: string, sections: list<array<string, mixed>>}
     */
    public function starter(string $chip, array $brand): array
    {
        $map = [
            'rfq' => ['Supplier quote request', 'Supplier quotations', 'RFQ {{rfq_number}}: {{price_request_title}}', '<p>Hello {{contact_first_name}},</p><p>Please send pricing for {{price_request_title}}. Responses are due {{response_due_date}}.</p>'],
            'follow_up' => ['Bid follow-up', 'Follow up', 'Following up on {{project_name}}', '<p>Hello {{contact_first_name}},</p><p>I am following up on {{project_name}} ({{project_number}}).</p>'],
            'intro' => ['Client introduction', 'Introduction', 'Introduction from {{company_name}}', '<p>Hello {{contact_first_name}},</p><p>My name is {{current_user_name}} with {{company_name}}.</p>'],
            'schedule' => ['Project schedule update', 'Schedule', 'Schedule update: {{project_name}}', '<p>Hello {{contact_first_name}},</p><p>Here is a schedule update for {{project_name}} at {{project_address}}.</p>'],
            'footer' => ['Company letter', 'General', '{{company_name}}', '<p>Hello {{contact_first_name}},</p>'],
        ];
        [$name, $category, $subject, $body] = $map[$chip] ?? $map['footer'];
        $sections = [
            $this->section('header', ['heading' => '{{company_name}}', 'body' => '{{project_name}}'], $brand, 0),
            $this->section('company', ['heading' => '{{company_name}}', 'body' => '<p>{{company_address}}</p><p>{{company_phone}}</p><p>{{company_email}}</p>'], $brand, 1),
            $this->section('text', ['body' => $body], $brand, 2),
            $this->section('footer', ['body' => '<p>{{company_name}}</p><p>This message may contain confidential information, including project details under NDA.</p>'], $brand, 3),
        ];

        return [
            'name' => $name,
            'category' => $category,
            'subject' => $subject,
            'sections' => $sections,
            'body' => $this->renderSections($sections),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $sections
     * @param  array<string, string>  $brand
     * @return list<array<string, mixed>>
     */
    private function withBrandLayout(array $sections, array $brand): array
    {
        $types = array_map(fn (array $section): string => (string) ($section['type'] ?? ''), $sections);

        if (! in_array('header', $types, true)) {
            array_unshift($sections, $this->section('header', [
                'heading' => '{{company_name}}',
                'body' => '',
            ], $brand, 90));
        }

        if (! in_array('footer', $types, true)) {
            $sections[] = $this->section('footer', [
                'body' => '<p>{{company_name}}</p><p>{{company_address}}</p><p>{{company_phone}} · {{company_email}}</p>',
            ], $brand, 91);
        }

        foreach ($sections as $index => $section) {
            if (($section['type'] ?? '') === 'header' && trim((string) ($section['logoUrl'] ?? '')) === '') {
                $sections[$index]['logoUrl'] = $brand['logo_url'];
            }
        }

        return array_values($sections);
    }

    private function chipFromPrompt(string $prompt): string
    {
        $text = strtolower($prompt);

        return match (true) {
            str_contains($text, 'rfq') || str_contains($text, 'quote') => 'rfq',
            str_contains($text, 'follow') => 'follow_up',
            str_contains($text, 'introduc') => 'intro',
            str_contains($text, 'schedule') => 'schedule',
            default => 'footer',
        };
    }

    private function messageText(mixed $content): string
    {
        if (is_string($content)) {
            return $content;
        }

        if (! is_array($content)) {
            return '';
        }

        $text = '';

        foreach ($content as $part) {
            $text .= is_string($part) ? $part : (string) ($part['text'] ?? '');
        }

        return $text;
    }
}
