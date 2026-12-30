<?php

namespace App\Services;

use App\Exceptions\AiDraftException;
use App\Models\ContactDirectory\EmailTemplate;
use App\Models\User;
use App\Services\ContactDirectory\EmailTemplateRenderer;
use App\Support\EmailPlainText;
use App\Support\MailHtmlSanitizer;

class MailboxComposeAssistant
{
    public function __construct(
        private AiAssistantService $assistant,
        private EmailTemplateRenderer $renderer,
    ) {}

    /**
     * Draft a new email. Recipients stay as the user typed them. Nothing is sent.
     *
     * @param  array{instruction?: string, chip?: string, to?: string, subject?: string, body?: string, template_uuid?: string}  $options
     * @return array{to: string, subject: string, body: string, fallback: bool, message: string}
     */
    public function draft(User $user, array $options = []): array
    {
        $values = $this->renderer->senderValues($user);
        $instruction = trim((string) ($options['instruction'] ?? ''));
        $chip = trim((string) ($options['chip'] ?? ''));
        $to = trim((string) ($options['to'] ?? ''));
        $currentSubject = trim((string) ($options['subject'] ?? ''));
        $currentBody = trim((string) ($options['body'] ?? ''));
        $template = $this->templateFor($user, (string) ($options['template_uuid'] ?? ''));
        $rendered = $template instanceof EmailTemplate
            ? $this->renderer->render($template, $values)
            : ['subject' => '', 'body' => ''];
        $fallback = $this->fallback($chip !== '' ? $chip : $this->chipFromText($instruction), $values, $rendered, $currentSubject, $currentBody);
        $draft = $fallback;
        $error = null;

        if ($instruction === '') {
            return [
                'to' => $to,
                'subject' => $draft['subject'],
                'body' => $draft['body'],
                'fallback' => true,
                'message' => 'Review the draft. Nothing is sent until you click Send.',
            ];
        }

        try {
            $result = $this->assistant->reply(
                [['role' => 'user', 'content' => mb_substr($instruction, 0, 500)]],
                null,
                [
                    'to' => $to,
                    'subject' => $currentSubject !== '' ? $currentSubject : $fallback['subject'],
                    'body' => $this->compactText($currentBody !== '' ? $currentBody : $fallback['body']),
                    'template_name' => $template?->name ?? '',
                    'template_subject' => $rendered['subject'],
                    'template_body' => $this->compactText($rendered['body']),
                    'intent' => $chip !== '' ? $chip : 'compose',
                ],
            );
            $parsed = $this->parse($result['reply'], $fallback);
            $draft = [
                'subject' => $parsed['subject'],
                'body' => MailHtmlSanitizer::sanitize($parsed['body']),
            ];
        } catch (AiDraftException $exception) {
            $error = $exception->getMessage();
        }

        return [
            'to' => $to,
            'subject' => $draft['subject'],
            'body' => $draft['body'],
            'fallback' => $error !== null,
            'message' => $error ?? 'Review the draft. Nothing is sent until you click Send.',
        ];
    }

    /**
     * @param  array<string, string>  $values
     * @param  array{subject: string, body: string}  $rendered
     * @return array{subject: string, body: string}
     */
    private function fallback(string $chip, array $values, array $rendered, string $currentSubject, string $currentBody): array
    {
        if ($rendered['subject'] !== '' || $rendered['body'] !== '') {
            return [
                'subject' => $rendered['subject'] !== '' ? $rendered['subject'] : ($currentSubject !== '' ? $currentSubject : 'Introduction from '.$values['company_name']),
                'body' => $rendered['body'] !== '' ? $rendered['body'] : $currentBody,
            ];
        }

        $name = $values['current_user_name'] !== '' ? $values['current_user_name'] : 'the team';
        $company = $values['company_name'];
        $starters = [
            'introduction' => [
                'Introduction from '.$company,
                '<p>Hello,</p><p>My name is '.e($name).' with '.e($company).'. We supply and install commercial doors, frames, and hardware, and I would like to introduce our team.</p><p>Please let me know a good time to talk.</p>',
            ],
            'follow_up' => [
                'Following up',
                '<p>Hello,</p><p>I am following up on my earlier note. Please let me know if you need anything else from '.e($company).'.</p>',
            ],
            'rfq' => [
                'Quote request',
                '<p>Hello,</p><p>Please send pricing for the requested door, frame, and hardware package. Let me know if you need sizes or a job address.</p>',
            ],
            'schedule' => [
                'Schedule update',
                '<p>Hello,</p><p>Here is a schedule update from '.e($company).'. Please reply if the dates need to change.</p>',
            ],
            'thanks' => [
                'Thank you',
                '<p>Hello,</p><p>Thank you for your time. Please reach out if I can help with anything else.</p>',
            ],
        ];
        [$subject, $body] = $starters[$chip] ?? $starters['introduction'];

        $plain = trim(html_entity_decode(strip_tags($currentBody)));
        $keepCurrent = $chip === '' && $plain !== '' && ! str_contains($currentBody, 'data-gateway-mail');

        return [
            'subject' => $currentSubject !== '' ? $currentSubject : $subject,
            'body' => $keepCurrent ? $currentBody : $body,
        ];
    }

    /**
     * @param  array{subject: string, body: string}  $fallback
     * @return array{subject: string, body: string}
     */
    private function parse(string $reply, array $fallback): array
    {
        $subject = $fallback['subject'];
        $body = $fallback['body'];

        if (preg_match('/^SUBJECT:\s*(.+)$/mi', $reply, $match) === 1) {
            $subject = trim($match[1]);
        }

        if (preg_match('/^BODY:\s*(.*)$/mis', $reply, $match) === 1 && trim($match[1]) !== '') {
            $body = trim($match[1]);
        }

        if ($body === strip_tags($body)) {
            $body = '<p>'.e($body).'</p>';
        }

        return [
            'subject' => mb_substr($subject, 0, 255),
            'body' => mb_substr($body, 0, 20000),
        ];
    }

    private function compactText(string $html): string
    {
        $plain = trim(html_entity_decode(strip_tags($html)));

        if ($plain === '' || (str_contains($html, 'data-gateway-mail') && mb_strlen($plain) < 8)) {
            return '';
        }

        return mb_substr(EmailPlainText::fromGraph('html', $html), 0, 1200);
    }

    private function chipFromText(string $text): string
    {
        $value = strtolower($text);

        return match (true) {
            str_contains($value, 'introduc') => 'introduction',
            str_contains($value, 'follow') => 'follow_up',
            str_contains($value, 'quote') || str_contains($value, 'rfq') => 'rfq',
            str_contains($value, 'schedule') => 'schedule',
            str_contains($value, 'thank') => 'thanks',
            default => 'introduction',
        };
    }

    private function templateFor(User $user, string $uuid): ?EmailTemplate
    {
        $uuid = trim($uuid);

        if ($uuid === '') {
            return null;
        }

        $template = EmailTemplate::query()->availableTo($user)->where('uuid', $uuid)->first();

        return $template instanceof EmailTemplate ? $template : null;
    }
}
