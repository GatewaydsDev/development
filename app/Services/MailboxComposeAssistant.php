<?php

namespace App\Services;

use App\Exceptions\AiDraftException;
use App\Models\Company;
use App\Models\ContactDirectory\ContactCompany;
use App\Models\ContactDirectory\EmailTemplate;
use App\Models\User;
use App\Services\ContactDirectory\EmailTemplateRenderer;
use App\Support\EmailPlainText;
use App\Support\MailHtmlSanitizer;
use App\Support\NdaAccess;
use Illuminate\Support\Facades\Schema;

class MailboxComposeAssistant
{
    public function __construct(
        private AiAssistantService $assistant,
        private EmailTemplateRenderer $renderer,
        private MailboxComposeLookup $lookup,
    ) {}

    /**
     * Draft a new email. Recipients stay as the user typed them. Nothing is sent.
     *
     * @param  array{instruction?: string, chip?: string, to?: string, subject?: string, body?: string, template_uuid?: string, company_uuid?: string, company_source?: string, known_values?: array<string, string>}  $options
     * @return array{to: string, subject: string, body: string, fallback: bool, message: string, values?: array<string, string>, companies?: list<array<string, string>>, needs_company?: bool, replace_only?: bool}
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

        $recordUuid = trim((string) ($options['record_uuid'] ?? $options['company_uuid'] ?? ''));
        $recordTable = trim((string) ($options['record_table'] ?? ''));
        $recordSource = trim((string) ($options['record_source'] ?? $options['company_source'] ?? ''));
        $fillChip = $this->fillChip($chip, $instruction);
        $lookupTable = $recordTable !== '' ? $recordTable : $this->lookup->tableFrom($instruction, $fillChip !== '' ? $fillChip : $chip);

        if ($recordUuid !== '' && ($lookupTable !== '' || $fillChip !== '')) {
            return $this->fillSelectedRecord(
                $user,
                $lookupTable !== '' ? $lookupTable : 'companies',
                $recordUuid,
                $recordSource,
                $fillChip !== '' ? $fillChip : 'fill_details',
                $to,
                $currentSubject,
                $currentBody,
                $options,
            );
        }

        if ($this->lookup->wantsPicker($instruction, $fillChip !== '' ? $fillChip : $chip) || in_array($fillChip, ['fill_company', 'fill_details', 'fill_project'], true)) {
            return $this->pickerDraft($user, $lookupTable !== '' ? $lookupTable : 'companies', $instruction, $to, $currentSubject, $currentBody);
        }

        if ($fillChip === 'fill_user') {
            return $this->fillDraft($user, $fillChip, $to, $currentSubject, $currentBody, $options);
        }

        if ($template instanceof EmailTemplate) {
            return $this->updateEmail([
                'to' => $to,
                'subject' => $currentSubject !== '' ? $currentSubject : ($template->subject ?: $fallback['subject']),
                'body' => $currentBody !== '' ? $currentBody : $this->renderer->toHtml($template->body),
                'values' => $values,
                'replace_only' => true,
                'fallback' => true,
                'message' => 'Review the draft. Nothing is sent until you click Send.',
            ]);
        }

        if ($instruction === '') {
            return $this->updateEmail([
                'to' => $to,
                'subject' => $draft['subject'],
                'body' => $draft['body'],
                'fallback' => true,
                'message' => 'Review the draft. Nothing is sent until you click Send.',
            ]);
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

        return $this->updateEmail([
            'to' => $to,
            'subject' => $draft['subject'],
            'body' => $draft['body'],
            'fallback' => $error !== null,
            'message' => $error ?? 'Review the draft. Nothing is sent until you click Send.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function pickerDraft(User $user, string $table, string $instruction, string $to, string $currentSubject, string $currentBody): array
    {
        $search = $this->lookup->searchFrom($instruction);
        $records = $this->lookup->records($user, $table, $search);
        $label = str_replace('_', ' ', $table);

        return [
            'action' => 'SHOW_RECORD_PICKER',
            'table' => $table,
            'search_query' => $search,
            'message' => $records === []
                ? 'No matching '.$label.' are available to fill this email.'
                : 'Here are your '.$label.'. Select one to fill the email fields:',
            'fill_variables' => false,
            'variables' => [],
            'to' => $to,
            'subject' => $currentSubject,
            'body' => $currentBody,
            'records' => $records,
            'companies' => $table === 'companies' ? array_map(fn (array $record): array => [
                'uuid' => $record['uuid'],
                'source' => $record['source'],
                'name' => $record['name'],
                'city' => $record['detail'],
                'type' => $record['source'],
            ], $records) : [],
            'needs_company' => $table === 'companies',
            'replace_only' => true,
            'fallback' => true,
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function fillSelectedRecord(
        User $user,
        string $table,
        string $uuid,
        string $source,
        string $fillChip,
        string $to,
        string $currentSubject,
        string $currentBody,
        array $options,
    ): array {
        $values = [
            ...$this->fillValues($user, $fillChip === 'fill_user' ? 'fill_user' : 'fill_details', $options),
            ...$this->lookup->valuesFor($user, $table, $uuid, $source),
        ];
        $values = array_filter($values, fn (mixed $value): bool => is_string($value) && trim($value) !== '');

        if ($values === [] || ($table === 'companies' && ($values['company_name'] ?? '') === '')) {
            return $this->pickerDraft($user, $table, '', $to, $currentSubject, $currentBody);
        }

        return $this->updateEmail([
            'to' => $to,
            'subject' => $currentSubject,
            'body' => $currentBody,
            'values' => $values,
            'replace_only' => true,
            'fallback' => true,
            'message' => $this->filledMessage($values),
        ]);
    }

    /**
     * @param  array<string, string>  $values
     */
    private function filledMessage(array $values): string
    {
        $fields = implode(', ', array_keys($values));

        return $fields === ''
            ? 'Review the draft, then send when you are ready.'
            : 'Updated '.$fields.'. Review them, then send when you are ready.';
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return array<string, mixed>
     */
    private function updateEmail(array $draft): array
    {
        $values = is_array($draft['values'] ?? null) ? $draft['values'] : [];

        return [
            ...$draft,
            'action' => 'UPDATE_EMAIL',
            'table' => null,
            'fill_variables' => $values !== [],
            'variables' => $values,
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

    private function fillChip(string $chip, string $instruction): string
    {
        $value = strtolower(trim($chip.' '.$instruction));

        if (in_array($chip, ['fill_company', 'fill_details', 'fill_user', 'fill_project'], true)) {
            return $chip;
        }

        return match (true) {
            str_contains($value, 'company information')
                || str_contains($value, 'company details')
                || str_contains($value, 'add company')
                || str_contains($value, 'fill company') => 'fill_company',
            str_contains($value, 'project information')
                || str_contains($value, 'project details')
                || str_contains($value, 'add project')
                || str_contains($value, 'fill project') => 'fill_project',
            str_contains($value, 'user information')
                || str_contains($value, 'sender information')
                || str_contains($value, 'my information')
                || str_contains($value, 'fill user') => 'fill_user',
            str_contains($value, 'fill this')
                || str_contains($value, 'fill the known')
                || str_contains($value, 'known template') => 'fill_details',
            default => '',
        };
    }

    /**
     * @param  array{company_uuid?: string, company_source?: string, known_values?: array<string, mixed>}  $options
     * @return array{to: string, subject: string, body: string, fallback: bool, message: string, values?: array<string, string>, companies?: list<array<string, string>>, needs_company?: bool, replace_only?: bool}
     */
    private function fillDraft(User $user, string $fillChip, string $to, string $currentSubject, string $currentBody, array $options): array
    {
        $companyUuid = trim((string) ($options['company_uuid'] ?? ''));
        $needsCompany = in_array($fillChip, ['fill_company', 'fill_details'], true);

        if ($needsCompany && $companyUuid === '') {
            return $this->pickerDraft($user, 'companies', '', $to, $currentSubject, $currentBody);
        }

        $values = $this->fillValues($user, $fillChip, $options);

        if ($needsCompany && ($values['company_name'] ?? '') === '') {
            return $this->pickerDraft($user, 'companies', '', $to, $currentSubject, $currentBody);
        }

        return $this->updateEmail([
            'to' => $to,
            'subject' => $currentSubject,
            'body' => $currentBody,
            'values' => $values,
            'replace_only' => true,
            'fallback' => true,
            'message' => $this->filledMessage($values),
        ]);
    }

    /**
     * @param  array{company_uuid?: string, company_source?: string, known_values?: array<string, mixed>}  $options
     * @return array<string, string>
     */
    private function fillValues(User $user, string $fillChip, array $options): array
    {
        $sender = $this->renderer->senderValues($user);
        $known = $this->knownValues($options['known_values'] ?? []);
        $values = [];

        if (in_array($fillChip, ['fill_user', 'fill_company', 'fill_details'], true)) {
            foreach (['current_user_name', 'user_title', 'user_email', 'user_phone', 'user_email_signature'] as $key) {
                $values[$key] = $sender[$key] ?? '';
            }
        }

        if (in_array($fillChip, ['fill_project', 'fill_details'], true)) {
            foreach ([
                'project_name', 'project_number', 'project_address', 'job_name', 'job_code', 'job_customer',
                'lead_contact_name', 'lead_company', 'lead_job_name', 'lead_city', 'lead_email',
                'contact_first_name', 'contact_last_name', 'contact_job_title', 'contact_email', 'contact_phone',
                'recipient_name', 'rfq_number', 'price_request_title', 'response_due_date', 'due_date',
            ] as $key) {
                if (($known[$key] ?? '') !== '') {
                    $values[$key] = $known[$key];
                }
            }
        }

        if (in_array($fillChip, ['fill_company', 'fill_details'], true)) {
            $values = [...$values, ...$this->selectedCompanyValues(
                $user,
                trim((string) ($options['company_uuid'] ?? '')),
                trim((string) ($options['company_source'] ?? '')),
            )];
        }

        return $values;
    }

    /**
     * @param  array<string, mixed>  $known
     * @return array<string, string>
     */
    private function knownValues(array $known): array
    {
        $values = [];

        foreach ($known as $key => $value) {
            if (! is_string($key) || ! is_scalar($value)) {
                continue;
            }

            $values[$key] = trim((string) $value);
        }

        return $values;
    }

    /**
     * @return array<string, string>
     */
    private function selectedCompanyValues(User $user, string $uuid, string $source): array
    {
        if ($uuid === '') {
            return [];
        }

        if ($source !== 'contact' && Schema::hasTable('companies')) {
            $company = Company::query()->where('uuid', $uuid)->where('is_active', true)->first();

            if ($company instanceof Company && NdaAccess::allows($user, $company)) {
                return $this->valuesFromCompany($company);
            }
        }

        if ($source !== 'company' && Schema::hasTable('contact_companies')) {
            $company = ContactCompany::query()
                ->tap(fn ($query) => NdaAccess::constrainContactCompanies($query, $user))
                ->where('uuid', $uuid)
                ->where('is_active', true)
                ->first();

            if ($company instanceof ContactCompany) {
                return $this->valuesFromContactCompany($company);
            }
        }

        return [];
    }

    /**
     * @return array<string, string>
     */
    private function valuesFromCompany(Company $company): array
    {
        $legal = trim((string) ($company->legal_name ?? ''));
        $name = trim((string) $company->name);
        $display = $legal !== '' ? $legal : $name;
        $cityLine = collect([$company->city, $company->state])->map(fn (mixed $part): string => trim((string) $part))->filter()->implode(', ');
        $postal = trim((string) ($company->postal_code ?? ''));
        $address = collect([
            $company->address_line_1,
            $company->address_line_2,
            trim($cityLine.($postal !== '' ? ' '.$postal : '')),
        ])->map(fn (mixed $part): string => trim((string) $part))->filter()->implode(', ');

        return [
            'company_name' => $display,
            'company_email' => trim((string) ($company->email ?? '')),
            'company_phone' => trim((string) ($company->phone_number ?? '')),
            'company_website' => trim((string) ($company->website_url ?? '')),
            'company_address' => $address,
            'lead_company' => $display,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function valuesFromContactCompany(ContactCompany $company): array
    {
        $company->loadMissing(['primaryPhone', 'primaryEmail', 'headquarters']);
        $address = $company->headquarters;
        $cityLine = collect([
            $address?->city ?: $company->city,
            $address?->state ?: $company->state,
        ])->map(fn (mixed $part): string => trim((string) $part))->filter()->implode(', ');
        $postal = trim((string) ($address?->postal_code ?: $company->postal_code));
        $line = collect([
            $address?->address_line_1 ?: $company->address_line_1,
            $address?->address_line_2 ?: $company->address_line_2,
            trim($cityLine.($postal !== '' ? ' '.$postal : '')),
        ])->map(fn (mixed $part): string => trim((string) $part))->filter()->implode(', ');
        $name = trim((string) $company->name);

        return [
            'company_name' => $name,
            'company_email' => trim((string) ($company->primaryEmail?->email_address ?? '')),
            'company_phone' => trim((string) ($company->primaryPhone?->phone_number ?? '')),
            'company_website' => trim((string) ($company->website ?? '')),
            'company_address' => $line,
            'lead_company' => $name,
            'lead_city' => trim((string) ($address?->city ?: $company->city)),
        ];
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
