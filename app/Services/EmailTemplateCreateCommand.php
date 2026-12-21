<?php

namespace App\Services;

use App\Exceptions\AiDraftException;
use App\Models\ContactDirectory\EmailTemplate;
use App\Models\User;
use App\Services\ContactDirectory\EmailTemplateRenderer;
use Illuminate\Support\Str;

class EmailTemplateCreateCommand
{
    public function __construct(
        private AiAssistantService $assistant,
        private EmailTemplateRenderer $renderer,
    ) {}

    /**
     * Create or fill a new email template. Returns null when the message is not a create request.
     *
     * @return array{reply: string, template: array{name: string, category: string, visibility: string, subject: string, body: string, fields: list<array{key: string, label: string}>}|null, saved: bool, open: array{href: string}|null}|null
     */
    public function match(User $user, string $message, ?string $page = null): ?array
    {
        if (! $this->isCreateRequest($message)) {
            return null;
        }

        if (! $user->hasPermission('manage-email-templates')) {
            return [
                'reply' => 'Email templates cannot be created from this account.',
                'template' => null,
                'saved' => false,
                'open' => null,
            ];
        }

        $draft = $this->applyOverrides($message, $this->defaultDraft($message));
        $draft = $this->adaptWithModel($message, $draft);
        $draft = $this->applyOverrides($message, $draft);
        $draft['body'] = $this->renderer->sanitize($this->renderer->toHtml($draft['body']));
        $draft['fields'] = $this->fields($draft['subject']."\n".$draft['body']);

        $onForm = is_string($page) && str_contains($page, '/contact-directory/email-templates');
        $save = ! $onForm || $this->asksToSave($message);

        if (! $save) {
            return [
                'reply' => 'The Add email template form is filled with “'.$draft['name'].'”. Review the name, category, visibility, subject, body, and fields, then save. Nothing was sent.',
                'template' => $draft,
                'saved' => false,
                'open' => null,
            ];
        }

        $template = EmailTemplate::query()->create([
            'name' => $draft['name'],
            'category' => $draft['category'],
            'subject' => $draft['subject'],
            'body' => $draft['body'],
            'is_active' => true,
            'owner_id' => $user->id,
            'visibility' => $draft['visibility'],
            'is_system' => false,
        ]);

        return [
            'reply' => 'Saved the “'.$template->name.'” template. The templates list is updated. Nothing was sent.',
            'template' => $draft,
            'saved' => true,
            'open' => $onForm ? null : ['href' => route('contact-directory.email-templates.index', absolute: false)],
        ];
    }

    public function isCreateRequest(string $message): bool
    {
        $text = mb_strtolower($message);
        $mentionsTemplate = preg_match('/\btemplates?\b/u', $text) === 1;
        $creates = preg_match('/\b(add|create|initiate|new|make|start|generate)\b/u', $text) === 1;
        $introduction = preg_match('/\b(introduction|intro|bid[- ]invitation|bid inquiry)\b/u', $text) === 1;

        if ($mentionsTemplate && $creates) {
            return true;
        }

        return $mentionsTemplate && $introduction && preg_match('/\b(adapt|populate|fill|use the example)\b/u', $text) === 1;
    }

    /**
     * @return array{name: string, category: string, visibility: string, subject: string, body: string}
     */
    private function defaultDraft(string $message): array
    {
        $introduction = preg_match('/\b(introduction|intro|bid[- ]invitation|bid inquiry|specialty|ballistic)/iu', $message) === 1
            || preg_match('/\b(add|create|initiate|new)\b.+\btemplates?\b/iu', $message) === 1;

        if (! $introduction) {
            return [
                'name' => 'New email template',
                'category' => 'General',
                'visibility' => 'organization',
                'subject' => '{{project_name}}',
                'body' => "Hi {{contact_first_name}},\n\n{{company_name}}\n\nBest regards,\n{{current_user_name}}",
            ];
        }

        return [
            'name' => 'Project & Scope Introduction (Specialty / Ballistics)',
            'category' => 'Bid Invitations',
            'visibility' => 'organization',
            'subject' => 'Bid Inquiry: {{project_name}} – {{scope_summary}} ({{company_name}})',
            'body' => implode("\n", [
                'Hi {{contact_first_name}},',
                '',
                '{{referrer_name}} with {{referrer_company}} forwarded your invitation for the {{project_name}} project. I would like to introduce Gateway Door Systems LLC, a Pennsylvania-based company specializing in the supply and professional installation of ballistic-rated, security and other specialty door assemblies.',
                '',
                'We are interested in preparing a competitive bid for the applicable {{scope_summary}} scope. Could you please extend a direct {{bid_platform}} invitation to our company at this email address, or provide access to the current bid documents, including {{addendum_or_amendment}}, revised drawings, door and frame schedules, hardware schedules, {{performance_requirements}}, Division 08 specifications and relevant RFI responses? We would also appreciate confirmation of whether you are seeking material supply only or supply and installation, along with any applicable bid forms or site requirements.',
                '',
                'With that information, we can complete our takeoff, obtain manufacturer pricing and work toward submitting a proposal by {{bid_due_date}} at {{bid_due_time}} {{timezone}}.',
                '',
                'Thank you for the opportunity. We look forward to working with you.',
                '',
                'Best regards,',
                '{{sender_name}}',
            ]),
        ];
    }

    /**
     * @param  array{name: string, category: string, visibility: string, subject: string, body: string}  $draft
     * @return array{name: string, category: string, visibility: string, subject: string, body: string}
     */
    private function adaptWithModel(string $message, array $draft): array
    {
        if (trim((string) config('services.ai.base_url')) === '' || trim((string) config('services.ai.chat_model')) === '') {
            return $this->mapFields($draft);
        }

        try {
            $adapted = $this->assistant->adaptEmailTemplate($message, $draft);
        } catch (AiDraftException) {
            return $this->mapFields($draft);
        }

        return $this->mapFields([
            'name' => $adapted['name'] !== '' ? $adapted['name'] : $draft['name'],
            'category' => $adapted['category'] !== '' ? $adapted['category'] : $draft['category'],
            'visibility' => $this->visibility($adapted['visibility'], $draft['visibility']),
            'subject' => $adapted['subject'] !== '' ? $adapted['subject'] : $draft['subject'],
            'body' => $adapted['body'] !== '' ? $adapted['body'] : $draft['body'],
        ]);
    }

    /**
     * @param  array{name: string, category: string, visibility: string, subject: string, body: string}  $draft
     * @return array{name: string, category: string, visibility: string, subject: string, body: string}
     */
    private function applyOverrides(string $message, array $draft): array
    {
        $replacements = [];

        if (preg_match('/\bscope(?:\s+summary)?\s+(?:to|as)\s+(.+?)(?=\s+and\s+(?:the\s+)?due date\b|$)/iu', $message, $match) === 1) {
            $replacements['scope_summary'] = trim($match[1], " \t.,;");
        }

        if (preg_match('/\bdue date\s+(?:to|as)\s+([A-Za-z]{3,9}\s+\d{1,2}(?:,\s*\d{4})?|\d{4}-\d{2}-\d{2}|\d{1,2}\/\d{1,2}(?:\/\d{2,4})?)/iu', $message, $match) === 1) {
            $replacements['bid_due_date'] = trim($match[1], " \t.,;");
        }

        if (preg_match('/\bdue time\s+(?:to|as)\s+([0-9]{1,2}(?::[0-9]{2})?\s*(?:am|pm)?)/iu', $message, $match) === 1) {
            $replacements['bid_due_time'] = trim($match[1], " \t.,;");
        }

        foreach ($replacements as $token => $value) {
            if ($value === '') {
                continue;
            }

            $draft['subject'] = str_replace('{{'.$token.'}}', $value, $draft['subject']);
            $draft['body'] = str_replace('{{'.$token.'}}', $value, $draft['body']);
        }

        return $this->mapFields($draft);
    }

    /**
     * @param  array{name: string, category: string, visibility: string, subject: string, body: string}  $draft
     * @return array{name: string, category: string, visibility: string, subject: string, body: string}
     */
    private function mapFields(array $draft): array
    {
        $aliases = [
            'name' => 'contact_first_name',
            'company' => 'company_name',
            'project' => 'project_name',
            'sender_name' => 'current_user_name',
        ];

        foreach ($aliases as $from => $to) {
            $draft['subject'] = str_replace('{{'.$from.'}}', '{{'.$to.'}}', $draft['subject']);
            $draft['body'] = str_replace('{{'.$from.'}}', '{{'.$to.'}}', $draft['body']);
        }

        $draft['name'] = Str::limit(trim($draft['name']), 255, '');
        $draft['category'] = Str::limit(trim($draft['category']), 255, '');
        $draft['subject'] = Str::limit(trim($draft['subject']), 255, '');

        return $draft;
    }

    /**
     * @return list<array{key: string, label: string}>
     */
    private function fields(string $text): array
    {
        preg_match_all('/\{\{\s*([a-z0-9_]+)\s*\}\}/i', $text, $matches);
        $labels = EmailTemplate::placeholders();
        $custom = [
            'referrer_name' => 'Referrer name',
            'referrer_company' => 'Referrer company',
            'scope_summary' => 'Scope summary',
            'bid_platform' => 'Bid platform',
            'addendum_or_amendment' => 'Addendum or amendment',
            'performance_requirements' => 'Performance requirements',
            'bid_due_date' => 'Bid due date',
            'bid_due_time' => 'Bid due time',
            'timezone' => 'Timezone',
        ];
        $fields = [];

        foreach (array_unique(array_map('strtolower', $matches[1] ?? [])) as $key) {
            $fields[] = [
                'key' => $key,
                'label' => $labels[$key] ?? $custom[$key] ?? Str::headline($key),
            ];
        }

        return $fields;
    }

    private function asksToSave(string $message): bool
    {
        return preg_match('/\b(save|store|persist|submit)\b/iu', $message) === 1;
    }

    private function visibility(string $value, string $fallback): string
    {
        $text = mb_strtolower(trim($value));

        if (in_array($text, EmailTemplate::VISIBILITIES, true)) {
            return $text;
        }

        if (str_contains($text, 'everyone') || str_contains($text, 'company') || str_contains($text, 'organization')) {
            return 'organization';
        }

        if (str_contains($text, 'only me') || str_contains($text, 'private')) {
            return 'private';
        }

        return $fallback;
    }
}
