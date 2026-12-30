<?php

namespace App\Services;

use App\Exceptions\AiDraftException;
use App\Exceptions\MicrosoftGraphException;
use App\Models\ContactDirectory\EmailTemplate;
use App\Models\Project;
use App\Models\User;
use App\Services\ContactDirectory\EmailTemplateRenderer;
use App\Support\AiSecretScanner;
use App\Support\EmailPlainText;
use App\Support\MailboxAiContext;
use App\Support\MailboxComposition;
use App\Support\MailboxReplyFilter;
use App\Support\MailboxReplyFreshness;
use App\Support\MailboxReplyMetadata;
use App\Support\MailHtmlSanitizer;
use App\Support\ProjectEmailContext;
use Illuminate\Support\Str;

class MailboxReplyAssistant
{
    public function __construct(
        private MicrosoftGraphMailService $graph,
        private AiAssistantService $assistant,
        private EmailTemplateRenderer $renderer,
        private ProjectEmailContext $projects,
        private AiSecretScanner $secrets,
    ) {}

    /**
     * @return array{notice: string, cards: list<array<string, mixed>>}
     */
    public function scan(User $user): array
    {
        $mailbox = $this->mailbox($user);

        if ($mailbox === null) {
            return [
                'notice' => 'No Microsoft 365 mailbox is assigned to this account.',
                'cards' => [],
            ];
        }

        if (! (bool) config('services.microsoft.read_mail')) {
            return [
                'notice' => 'Microsoft 365 mail listing is off in this environment. Open the live mailbox to check unread mail.',
                'cards' => [],
            ];
        }

        try {
            $page = $this->graph->actingAs($user)->listFolder($mailbox, 'inbox', null, 'unread');
        } catch (MicrosoftGraphException $exception) {
            return [
                'notice' => $exception->getMessage(),
                'cards' => [],
            ];
        }

        $cards = [];

        foreach ($page['messages'] as $summary) {
            if (! is_array($summary)) {
                continue;
            }

            $from = (string) ($summary['from'] ?? '');
            $subject = (string) ($summary['subject'] ?? '');
            $preview = (string) ($summary['preview'] ?? '');

            if (! MailboxReplyFreshness::isFresh($summary['received_at'] ?? null)) {
                continue;
            }

            if (MailboxReplyFilter::skip($from, $subject, $preview)) {
                continue;
            }

            $cards[] = $this->card($user, $mailbox, $summary);

            if (count($cards) >= 5) {
                break;
            }
        }

        if ($cards === []) {
            return [
                'notice' => 'No unread inbox messages from today need a reply. Older unread mail was left out.',
                'cards' => [],
            ];
        }

        return [
            'notice' => 'Review each draft. Nothing is sent until you approve it.',
            'cards' => $cards,
        ];
    }

    /**
     * @param  array<string, mixed>  $summary
     * @return array<string, mixed>
     */
    public function draftCard(User $user, array $summary): array
    {
        $mailbox = $this->mailbox($user);

        if ($mailbox === null) {
            throw new MicrosoftGraphException('No Microsoft 365 mailbox is assigned to this account.');
        }

        return $this->card($user, $mailbox, $summary);
    }

    /**
     * @param  array{to: string, cc?: string, subject: string, body: string, acknowledge_flags?: bool}  $draft
     */
    public function approve(User $user, array $draft): void
    {
        $mailbox = $this->mailbox($user);

        if ($mailbox === null) {
            throw new MicrosoftGraphException('No Microsoft 365 mailbox is assigned to this account.');
        }

        $to = $this->addresses($draft['to'] ?? '', $mailbox);
        $cc = $this->addresses($draft['cc'] ?? '', $mailbox, $to);
        $subject = trim((string) ($draft['subject'] ?? ''));
        $body = trim((string) ($draft['body'] ?? ''));
        $text = $subject.' '.$body;

        if ($to === []) {
            throw new MicrosoftGraphException('Add at least one recipient before approving.');
        }

        if ($subject === '' || mb_strlen(trim(strip_tags($body))) < 8) {
            throw new MicrosoftGraphException('Write a subject and a reply before approving.');
        }

        if (preg_match('/\[VERIFY:/', $text) === 1 && ($draft['acknowledge_flags'] ?? false) !== true) {
            throw new MicrosoftGraphException('Fill in, remove, or acknowledge every [VERIFY: ...] flag before sending.');
        }

        $leftover = $this->renderer->leftoverPlaceholders($text);

        if ($leftover !== []) {
            throw new MicrosoftGraphException('Fill in or remove these placeholders before sending: {{'.implode('}}, {{', $leftover).'}}');
        }

        if ($this->secrets->detect($text) !== null) {
            throw new MicrosoftGraphException('Remove passwords, keys, or government identifiers before sending.');
        }

        $type = $body !== strip_tags($body) ? 'HTML' : 'Text';
        $composed = app(MailboxComposition::class)->apply($user, $body, $type, []);

        $this->graph->actingAs($user)->sendComposed(
            '',
            $to,
            $subject,
            $composed['content'],
            $composed['type'],
            $cc,
        );
    }

    /**
     * @param  array{to?: string, cc?: string, subject?: string, body?: string}  $draft
     */
    public function saveDraft(User $user, array $draft): string
    {
        $mailbox = $this->mailbox($user);

        if ($mailbox === null) {
            throw new MicrosoftGraphException('No Microsoft 365 mailbox is assigned to this account.');
        }

        $to = $this->addresses((string) ($draft['to'] ?? ''), $mailbox);
        $cc = $this->addresses((string) ($draft['cc'] ?? ''), $mailbox, $to);
        $subject = trim((string) ($draft['subject'] ?? ''));
        $body = trim((string) ($draft['body'] ?? ''));

        if ($subject === '' && $body === '' && $to === []) {
            throw new MicrosoftGraphException('Write a subject, a recipient, or a message before saving the draft.');
        }

        $type = $body !== strip_tags($body) ? 'HTML' : 'Text';

        return $this->graph->actingAs($user)->saveDraft('', null, $to, $subject !== '' ? $subject : '(No subject)', $body, $type, $cc);
    }

    /**
     * @param  array{name: string, subject: string, body: string, category?: string}  $template
     */
    public function saveTemplate(User $user, array $template): EmailTemplate
    {
        $name = trim((string) ($template['name'] ?? ''));
        $subject = trim((string) ($template['subject'] ?? ''));
        $body = $this->renderer->sanitize((string) ($template['body'] ?? ''));
        $text = trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />'], ' ', $body))));

        if ($name === '' || $subject === '' || $text === '') {
            throw new MicrosoftGraphException('Name the template and keep a subject and body before saving.');
        }

        return EmailTemplate::query()->create([
            'name' => mb_substr($name, 0, 255),
            'category' => trim((string) ($template['category'] ?? 'mailbox')) ?: 'mailbox',
            'subject' => mb_substr($subject, 0, 255),
            'body' => $body,
            'is_active' => true,
            'owner_id' => $user->id,
            'visibility' => 'private',
            'is_system' => false,
        ]);
    }

    /**
     * @param  array<string, mixed>  $summary
     * @return array<string, mixed>
     */
    private function card(User $user, string $mailbox, array $summary): array
    {
        $encodedId = (string) ($summary['id'] ?? '');
        $messageId = EmailPlainText::decodeMessageId($encodedId) ?? '';
        $message = [
            'from' => (string) ($summary['from'] ?? ''),
            'to' => is_array($summary['to'] ?? null) ? $summary['to'] : [],
            'cc' => [],
            'subject' => (string) ($summary['subject'] ?? ''),
            'body' => (string) ($summary['preview'] ?? ''),
            'has_attachments' => (bool) ($summary['has_attachments'] ?? false),
        ];

        if ($messageId !== '') {
            try {
                $opened = $this->graph->actingAs($user)->readMessage($mailbox, $messageId, false, false);
                $message = array_merge($message, $opened);
            } catch (MicrosoftGraphException) {
                // Keep the unread preview when the full message cannot be opened.
            }
        }

        $thread = $this->graph->actingAs($user)->conversationThread(
            $mailbox,
            (string) ($summary['conversation_id'] ?? ''),
        );
        $metadata = MailboxReplyMetadata::extract($summary, $message);
        $project = $this->project($user, $metadata['project_name'], $metadata['subject']);
        $values = $this->values($user, $metadata, $project);
        $haystack = mb_strtolower($metadata['subject'].' '.$message['body'].' '.$metadata['project_name']);
        $template = $this->matchTemplate($user, $haystack);
        $recipients = $this->replyRecipients($mailbox, $message, $thread);
        $flags = MailboxReplyMetadata::flags($metadata['subject'].' '.$message['body']);
        $senderName = $this->senderName($user, $mailbox);

        if ($this->secrets->detect($metadata['subject'].' '.$message['body']) !== null) {
            $flags[] = '[VERIFY: message looks like it contains a secret]';
        }

        if ($template instanceof EmailTemplate) {
            $rendered = $this->renderer->render($template, $values);
            $draft = $this->draftFromTemplate($user, $template, $rendered, $metadata, $message, $thread, $recipients, $senderName, $flags);
            $action = $recipients['cc'] !== '' ? 'Reply All' : 'Reply';
            $templateName = $template->name;
            $proposed = null;
        } else {
            $proposed = $this->proposedTemplate($metadata, $senderName);
            $draft = [
                'to' => $recipients['to'],
                'cc' => $recipients['cc'],
                'subject' => $this->replySubject($metadata['subject']),
                'body' => '',
            ];
            $action = 'Hold for Info';
            $templateName = 'NEW TEMPLATE - Approval Needed';
            $flags[] = '[VERIFY: no approved template matches this email]';
        }

        $flags = array_values(array_unique([...$flags, ...MailboxReplyMetadata::flags($draft['body'])]));

        foreach ($this->renderer->leftoverPlaceholders($draft['subject'].' '.$draft['body']) as $placeholder) {
            $flags[] = '[VERIFY: fill {{'.$placeholder.'}}]';
        }

        return [
            'id' => $encodedId !== '' ? $encodedId : Str::lower(Str::random(12)),
            'action' => $action,
            'to' => $draft['to'],
            'cc' => $draft['cc'],
            'subject' => $draft['subject'],
            'template_used' => $templateName,
            'flags' => array_values(array_unique($flags)),
            'body' => $draft['body'],
            'sender' => $metadata['sender'],
            'incoming_subject' => $metadata['subject'],
            'project_name' => $project?->name ?: $metadata['project_name'],
            'rfq_number' => $metadata['rfq_number'],
            'deadline' => $metadata['deadline'],
            'questions' => $metadata['questions'],
            'has_attachments' => $metadata['has_attachments'],
            'received_at' => $message['received_at'] ?? $summary['received_at'] ?? null,
            'to_recipients' => is_array($message['to'] ?? null) ? $message['to'] : [],
            'cc_recipients' => is_array($message['cc'] ?? null) ? $message['cc'] : [],
            'original_body' => mb_substr((string) ($message['body'] ?? $summary['preview'] ?? ''), 0, 4000),
            'attachments_note' => $metadata['has_attachments']
                ? 'This message has attachments or links. Open the original before sending files.'
                : 'No attachments were listed on this message.',
            'thread' => array_map(fn (array $item): array => [
                'from' => (string) ($item['from'] ?? ''),
                'subject' => (string) ($item['subject'] ?? ''),
                'preview' => (string) ($item['preview'] ?? ''),
            ], $thread),
            'proposed_template' => $proposed,
            'template_id' => $template instanceof EmailTemplate ? $template->id : null,
            'status' => $proposed === null ? 'pending_approval' : 'pending_template_approval',
            'href' => route('mailbox.index', ['folder' => 'inbox', 'message' => $encodedId]),
        ];
    }

    /**
     * @param  array{subject: string, body: string, unresolved?: list<string>}  $rendered
     * @param  array<string, mixed>  $metadata
     * @param  array<string, mixed>  $message
     * @param  list<array<string, mixed>>  $thread
     * @param  array{to: string, cc: string}  $recipients
     * @param  list<string>  $flags
     * @return array{to: string, cc: string, subject: string, body: string}
     */
    private function draftFromTemplate(
        User $user,
        EmailTemplate $template,
        array $rendered,
        array $metadata,
        array $message,
        array $thread,
        array $recipients,
        string $senderName,
        array $flags,
    ): array {
        $keptBody = $this->keptTemplateBody($rendered['body'], $senderName, $flags);
        $fallback = [
            'to' => $recipients['to'],
            'cc' => $recipients['cc'],
            'subject' => $this->replySubject($rendered['subject'] !== '' ? $rendered['subject'] : $metadata['subject']),
            'body' => $keptBody,
        ];

        try {
            $result = $this->assistant->reply(
                [['role' => 'user', 'content' => 'Draft the reply for this unread email.']],
                null,
                null,
                $this->instructions($user, $template, $rendered, $metadata, $message, $thread, $recipients, $senderName),
            );
        } catch (AiDraftException) {
            return $fallback;
        }

        $parsed = $this->parseDraft($result['reply'], $fallback);

        return [
            ...$parsed,
            'body' => $keptBody,
        ];
    }

    /**
     * @param  array{subject: string, body: string}  $rendered
     * @param  array<string, mixed>  $metadata
     * @param  array<string, mixed>  $message
     * @param  list<array<string, mixed>>  $thread
     * @param  array{to: string, cc: string}  $recipients
     */
    private function instructions(
        User $user,
        EmailTemplate $template,
        array $rendered,
        array $metadata,
        array $message,
        array $thread,
        array $recipients,
        string $senderName,
    ): string {
        $threadLines = [];

        foreach ($thread as $item) {
            $threadLines[] = trim(($item['from'] ?? '').' | '.($item['subject'] ?? '').' | '.($item['preview'] ?? ''));
        }

        return implode("\n", [
            'You draft mailbox replies for Gateway Door Systems staff. Do not send email.',
            'Use only facts in the blocks below. Never invent a price, lead time, rating, recipient, or date.',
            'If a fact is missing, write [VERIFY: what is missing].',
            'Keep Larry on Cc when larryd@gateway-ds.com is already on the thread.',
            'Sign off as '.$senderName.'.',
            'Return only this shape:',
            'ACTION: Reply or Reply All or Hold for Info',
            'TO: addresses',
            'CC: addresses',
            'SUBJECT: RE: ...',
            'TEMPLATE: '.$template->name,
            'FLAGS: none or [VERIFY: ...]',
            'BODY:',
            'the reply as short HTML paragraphs.',
            '<incoming_email>',
            'from: '.($metadata['sender'] ?? ''),
            'subject: '.($metadata['subject'] ?? ''),
            'project: '.($metadata['project_name'] ?? ''),
            'rfq: '.($metadata['rfq_number'] ?? ''),
            'deadline: '.($metadata['deadline'] ?? ''),
            'questions: '.implode(' | ', $metadata['questions'] ?? []),
            'attachments: '.(($metadata['has_attachments'] ?? false) ? 'yes' : 'no'),
            'body: '.mb_substr((string) ($message['body'] ?? ''), 0, 4000),
            '</incoming_email>',
            '<thread>'.implode("\n", $threadLines).'</thread>',
            '<template>',
            'name: '.$template->name,
            'subject: '.$rendered['subject'],
            'body: '.mb_substr(strip_tags($rendered['body']), 0, 3000),
            '</template>',
            '<recipients>to: '.$recipients['to'].' cc: '.$recipients['cc'].'</recipients>',
            '<sender>'.$senderName.' '.($user->email ?? '').'</sender>',
        ]);
    }

    /**
     * @param  array{to: string, cc: string, subject: string, body: string}  $fallback
     * @return array{to: string, cc: string, subject: string, body: string}
     */
    private function parseDraft(string $reply, array $fallback): array
    {
        $to = $this->line($reply, 'TO') ?: $fallback['to'];
        $cc = $this->line($reply, 'CC');
        $subject = $this->line($reply, 'SUBJECT') ?: $fallback['subject'];
        $body = $fallback['body'];

        if (preg_match('/^BODY:\s*(.*)$/mis', $reply, $match) === 1 && trim($match[1]) !== '') {
            $body = trim($match[1]);
        }

        return [
            'to' => $to,
            'cc' => strcasecmp($cc, 'none') === 0 ? '' : $cc,
            'subject' => mb_substr($subject, 0, 255),
            'body' => mb_substr($body, 0, 20000),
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

    /**
     * @param  array<string, mixed>  $message
     * @param  list<array<string, mixed>>  $thread
     * @param  array{current: string, previous: string}  $split
     * @param  array{rfq_numbers: list<string>, project_names: list<string>, specs: list<string>, contacts: list<string>}  $detected
     * @param  array<string, mixed>  $metadata
     * @param  array{to: string, cc: string}  $recipients
     * @param  array{subject: string, body: string, unresolved?: list<string>}  $rendered
     */
    private function messageInstructions(
        User $user,
        array $message,
        array $thread,
        array $split,
        array $detected,
        array $metadata,
        array $recipients,
        string $senderName,
        ?EmailTemplate $template,
        array $rendered,
        string $instruction,
        string $folder,
        string $status,
        string $mode = 'reply_all',
    ): string {
        $threadLines = [];

        foreach ($thread as $item) {
            $threadLines[] = trim(($item['from'] ?? '').' | '.($item['subject'] ?? '').' | '.($item['preview'] ?? ''));
        }

        $lines = [
            $mode === 'forward'
                ? 'You draft a short forward note for Gateway Door Systems staff. Do not send email. Leave To and Cc empty so the user can choose recipients.'
                : 'You draft mailbox replies for Gateway Door Systems staff. Do not send email.',
            'Use only facts in the blocks below. Never invent a price, lead time, rating, recipient, job address, or date.',
            'If a fact is missing, write [VERIFY: what is missing].',
            $mode === 'forward'
                ? 'Write a brief note that introduces the forwarded message. Do not answer as if this were a reply to the sender.'
                : 'Answer explicit questions in the current message, including job-address requests, pending sizes, no-quote notices, and closed-office notes.',
            'Keep every reply-all recipient already on the thread, including larryd@gateway-ds.com and ricardo@gateway-ds.com when they are present.',
            'Sign off as '.$senderName.'.',
            'Return only this shape:',
            $mode === 'forward' ? 'ACTION: Forward' : 'ACTION: Reply or Reply All',
            'TO: addresses',
            'CC: addresses',
            $mode === 'forward' ? 'SUBJECT: FW: ...' : 'SUBJECT: RE: ...',
            'FLAGS: none or [VERIFY: ...]',
            'BODY:',
            'the reply as short HTML paragraphs.',
            '<incoming_email>',
            'from: '.($message['from'] ?? ''),
            'to: '.implode(', ', is_array($message['to'] ?? null) ? $message['to'] : []),
            'cc: '.implode(', ', is_array($message['cc'] ?? null) ? $message['cc'] : []),
            'subject: '.($metadata['subject'] ?? ''),
            'folder: '.$folder,
            'status: '.$status,
            'project: '.($metadata['project_name'] ?? ''),
            'rfq: '.($metadata['rfq_number'] ?? ''),
            'deadline: '.($metadata['deadline'] ?? ''),
            'questions: '.implode(' | ', $metadata['questions'] ?? []),
            'body_current: '.mb_substr($split['current'], 0, 4000),
            'body_previous_reply: '.mb_substr($split['previous'], 0, 3000),
            '</incoming_email>',
            '<detected>',
            'rfq_numbers: '.implode(', ', $detected['rfq_numbers']),
            'project_names: '.implode(', ', $detected['project_names']),
            'specs: '.implode(', ', $detected['specs']),
            'contacts: '.implode(', ', $detected['contacts']),
            '</detected>',
            '<thread>'.implode("\n", $threadLines).'</thread>',
            '<recipients>to: '.$recipients['to'].' cc: '.$recipients['cc'].'</recipients>',
            '<sender>'.$senderName.' '.($user->email ?? '').'</sender>',
        ];

        if ($template instanceof EmailTemplate) {
            $lines[] = '<template>';
            $lines[] = 'name: '.$template->name;
            $lines[] = 'subject: '.$rendered['subject'];
            $lines[] = 'body: '.mb_substr(strip_tags($rendered['body']), 0, 3000);
            $lines[] = 'Fill leftover placeholders from the thread. Do not invent unverified pricing or specs.';
            $lines[] = '</template>';
        }

        if ($instruction !== '') {
            $lines[] = '<instruction>'.mb_substr($instruction, 0, 500).'</instruction>';
        }

        return implode("\n", $lines);
    }

    private function matchTemplate(User $user, string $haystack): ?EmailTemplate
    {
        $best = null;
        $bestScore = 0;

        foreach (EmailTemplate::query()->availableTo($user)->get() as $template) {
            $score = 0;
            $words = preg_split('/[^a-z0-9]+/i', mb_strtolower($template->name.' '.$template->category.' '.$template->subject)) ?: [];

            foreach (array_unique($words) as $word) {
                if (strlen($word) < 4 || in_array($word, ['with', 'from', 'this', 'that', 'your', 'have'], true)) {
                    continue;
                }

                if (str_contains($haystack, $word)) {
                    $score++;
                }
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $template;
            }
        }

        return $bestScore >= 1 ? $best : null;
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array{name: string, category: string, subject: string, body: string}
     */
    private function proposedTemplate(array $metadata, string $senderName): array
    {
        $intent = $metadata['rfq_number'] !== '' ? 'RFQ reply' : 'Email reply';

        return [
            'name' => $intent,
            'category' => 'mailbox',
            'subject' => 'RE: {{project_name}}',
            'body' => '<p>Hello {{contact_name}},</p><p>Thank you for the note about {{project_name}} {{rfq_number}}.</p><p>Due date: {{due_date}}</p><p>[VERIFY: answer the sender using only confirmed facts]</p><p>'.$senderName.'</p>',
        ];
    }

    /**
     * @param  array<string, mixed>  $card
     * @return array<string, mixed>
     */
    public function fillFromTemplate(User $user, EmailTemplate $template, array $card): array
    {
        $mailbox = $this->mailbox($user);

        if ($mailbox === null) {
            throw new MicrosoftGraphException('No Microsoft 365 mailbox is assigned to this account.');
        }

        $metadata = [
            'sender' => (string) ($card['sender'] ?? ''),
            'sender_email' => MailboxReplyMetadata::email((string) ($card['sender'] ?? '')),
            'subject' => (string) ($card['incoming_subject'] ?? ''),
            'project_name' => (string) ($card['project_name'] ?? ''),
            'rfq_number' => (string) ($card['rfq_number'] ?? ''),
            'deadline' => (string) ($card['deadline'] ?? ''),
            'questions' => is_array($card['questions'] ?? null) ? $card['questions'] : [],
            'has_attachments' => (bool) ($card['has_attachments'] ?? false),
        ];
        $project = $this->project($user, $metadata['project_name'], $metadata['subject']);
        $values = $this->values($user, $metadata, $project);
        $rendered = $this->renderer->render($template, $values);
        $recipients = [
            'to' => (string) ($card['to'] ?? ''),
            'cc' => (string) ($card['cc'] ?? ''),
        ];
        $flags = MailboxReplyMetadata::flags($metadata['subject'].' '.(string) ($card['original_body'] ?? ''));
        $draft = $this->draftFromTemplate(
            $user,
            $template,
            $rendered,
            $metadata,
            ['body' => (string) ($card['original_body'] ?? '')],
            is_array($card['thread'] ?? null) ? $card['thread'] : [],
            $recipients,
            $this->senderName($user, $mailbox),
            $flags,
        );

        foreach ($this->renderer->leftoverPlaceholders($draft['subject'].' '.$draft['body']) as $placeholder) {
            $flags[] = '[VERIFY: fill {{'.$placeholder.'}}]';
        }

        $card['to'] = $draft['to'];
        $card['cc'] = $draft['cc'];
        $card['subject'] = $draft['subject'];
        $card['body'] = $draft['body'];
        $card['template_used'] = $template->name;
        $card['template_id'] = $template->id;
        $card['proposed_template'] = null;
        $card['status'] = 'pending_approval';
        $card['action'] = $recipients['cc'] !== '' ? 'Reply All' : 'Reply';
        $card['flags'] = array_values(array_unique($flags));

        return $card;
    }

    /**
     * Draft a reply for one mailbox message. Recipients stay on the reply rules;
     * the model only fills subject and body. Nothing is sent.
     *
     * @param  array{mode?: string, instruction?: string, template_uuid?: string, folder?: string, status?: string}  $options
     * @return array<string, mixed>
     */
    public function draftForMessage(User $user, string $encodedId, array $options = []): array
    {
        $mailbox = $this->mailbox($user);

        if ($mailbox === null) {
            throw new MicrosoftGraphException('No Microsoft 365 mailbox is assigned to this account.');
        }

        if (! (bool) config('services.microsoft.read_mail')) {
            throw new MicrosoftGraphException('Microsoft 365 mail listing is off in this environment. Open the live mailbox to draft a reply.');
        }

        $messageId = EmailPlainText::decodeMessageId($encodedId);

        if ($messageId === null) {
            throw new MicrosoftGraphException('That message could not be opened.');
        }

        $opened = $this->graph->actingAs($user)->readMessage($mailbox, $messageId, false, false);
        $html = trim((string) ($opened['html'] ?? ''));
        $raw = $html !== '' ? $html : (string) ($opened['body'] ?? '');
        $body = MailHtmlSanitizer::sanitize($raw);
        $plain = EmailPlainText::fromGraph($html !== '' ? 'html' : 'text', $body);
        $opened['body'] = $plain !== '' ? $plain : strip_tags($body);
        $thread = $this->graph->actingAs($user)->conversationThread(
            $mailbox,
            (string) ($opened['conversation_id'] ?? ''),
        );
        $split = MailboxAiContext::splitBodies((string) $opened['body']);
        $detected = MailboxAiContext::detect($opened);
        $metadata = MailboxReplyMetadata::extract(['subject' => (string) ($opened['subject'] ?? '')], $opened);
        $project = $this->project($user, $metadata['project_name'], $metadata['subject']);
        $values = $this->values($user, $metadata, $project);
        $mode = in_array(($options['mode'] ?? 'reply_all'), ['reply', 'reply_all', 'forward', 'ai_mode'], true)
            ? (string) $options['mode']
            : 'reply_all';
        $forward = $mode === 'forward';
        $recipients = $forward
            ? ['to' => '', 'cc' => '']
            : $this->draftRecipients($mailbox, $opened, $thread, $mode === 'reply' ? 'reply' : 'reply_all');
        $template = $this->templateFor($user, (string) ($options['template_uuid'] ?? ''));
        $rendered = $template instanceof EmailTemplate
            ? $this->renderer->render($template, $values)
            : ['subject' => '', 'body' => '', 'unresolved' => []];
        $senderName = $this->senderName($user, $mailbox);
        $flags = MailboxReplyMetadata::flags($metadata['subject'].' '.$opened['body']);
        $instruction = trim((string) ($options['instruction'] ?? ''));

        if ($this->secrets->detect($metadata['subject'].' '.$opened['body'].' '.$instruction) !== null) {
            $flags[] = '[VERIFY: message looks like it contains a secret]';
        }

        $fallbackBody = $rendered['body'] !== ''
            ? $this->keptTemplateBody($rendered['body'], $senderName, $flags)
            : $this->plainDraft('<p>Thank you for the message.</p>', $senderName, $flags);
        $fallback = [
            'to' => $recipients['to'],
            'cc' => $recipients['cc'],
            'subject' => $forward
                ? $this->forwardSubject($rendered['subject'] !== '' ? $rendered['subject'] : $metadata['subject'])
                : $this->replySubject($rendered['subject'] !== '' ? $rendered['subject'] : $metadata['subject']),
            'body' => $fallbackBody,
        ];
        $draft = $fallback;
        $error = null;

        try {
            $result = $this->assistant->reply(
                [['role' => 'user', 'content' => 'Draft the reply for this mailbox message.']],
                null,
                null,
                $this->messageInstructions(
                    $user,
                    $opened,
                    $thread,
                    $split,
                    $detected,
                    $metadata,
                    $recipients,
                    $senderName,
                    $template,
                    $rendered,
                    $instruction,
                    (string) ($options['folder'] ?? 'inbox'),
                    (string) ($options['status'] ?? ''),
                    $mode,
                ),
            );
            $parsed = $this->parseDraft($result['reply'], $fallback);
            $draft = [
                'to' => $recipients['to'],
                'cc' => $recipients['cc'],
                'subject' => $forward
                    ? $this->forwardSubject($parsed['subject'] !== '' ? $parsed['subject'] : $fallback['subject'])
                    : $this->replySubject($parsed['subject'] !== '' ? $parsed['subject'] : $fallback['subject']),
                'body' => $rendered['body'] !== ''
                    ? $fallbackBody
                    : MailHtmlSanitizer::sanitize($parsed['body']),
            ];
        } catch (AiDraftException $exception) {
            $error = $exception->getMessage();
        }

        foreach ($this->renderer->leftoverPlaceholders($draft['subject'].' '.$draft['body']) as $placeholder) {
            $flags[] = '[VERIFY: fill {{'.$placeholder.'}}]';
        }

        return [
            'to' => $draft['to'],
            'cc' => $draft['cc'],
            'subject' => $draft['subject'],
            'body' => $draft['body'],
            'flags' => array_values(array_unique($flags)),
            'template_used' => $template?->name,
            'template_uuid' => $template?->uuid,
            'from' => (string) ($opened['from'] ?? ''),
            'body_current' => $split['current'],
            'body_previous_reply' => $split['previous'],
            'detected' => $detected,
            'folder' => (string) ($options['folder'] ?? 'inbox'),
            'status' => (string) ($options['status'] ?? ''),
            'action' => $forward ? 'forward' : ($mode === 'reply' ? 'reply' : 'reply_all'),
            'candidates' => $this->recipientCandidates($mailbox, $opened, $thread),
            'fallback' => $error !== null,
            'message' => $error ?? 'Review the draft. Nothing is sent until you confirm.',
        ];
    }

    /**
     * @return list<array{id: int, uuid: string, name: string, subject: string}>
     */
    public function templatesFor(User $user): array
    {
        return EmailTemplate::query()
            ->availableTo($user)
            ->orderBy('name')
            ->get(['id', 'uuid', 'name', 'subject'])
            ->map(fn (EmailTemplate $template): array => [
                'id' => $template->id,
                'uuid' => $template->uuid,
                'name' => $template->name,
                'subject' => $template->subject,
            ])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $message
     * @param  list<array<string, mixed>>  $thread
     * @return array{to: string, cc: string}
     */
    public function draftRecipients(string $mailbox, array $message, array $thread, string $mode = 'reply_all'): array
    {
        $from = MailboxReplyMetadata::email((string) ($message['from'] ?? ''));
        $own = strtolower($mailbox);
        $fromUs = $from === $own;
        $to = [];
        $cc = [];

        if ($fromUs) {
            foreach ($message['to'] ?? [] as $address) {
                $email = MailboxReplyMetadata::email((string) $address);

                if ($email !== '' && $email !== $own) {
                    $to[] = $email;
                }
            }
        } elseif ($from !== '') {
            $to[] = $from;
        }

        if ($mode !== 'reply') {
            foreach ([...($message['to'] ?? []), ...($message['cc'] ?? [])] as $address) {
                $email = MailboxReplyMetadata::email((string) $address);

                if ($email !== '' && $email !== $own && ! in_array($email, $to, true)) {
                    $cc[] = $email;
                }
            }

            foreach ($thread as $item) {
                foreach ([...($item['to'] ?? []), ...($item['cc'] ?? [])] as $address) {
                    $email = MailboxReplyMetadata::email((string) $address);

                    if ($email !== '' && $email !== $own && ! in_array($email, $to, true) && ! in_array($email, $cc, true)) {
                        $cc[] = $email;
                    }
                }
            }
        }

        return [
            'to' => implode(', ', array_values(array_unique($to))),
            'cc' => implode(', ', array_values(array_unique($cc))),
        ];
    }

    /**
     * @param  array<string, mixed>  $message
     * @param  list<array<string, mixed>>  $thread
     * @return list<array{email: string, label: string}>
     */
    public function recipientCandidates(string $mailbox, array $message, array $thread): array
    {
        $own = strtolower($mailbox);
        $seen = [];
        $items = [];
        $add = function (string $value) use (&$seen, &$items, $own): void {
            $email = MailboxReplyMetadata::email($value);
            $label = trim(preg_replace('/<[^>]+>/', '', $value) ?? $value);

            if ($email === '' || $email === $own || isset($seen[$email])) {
                return;
            }

            $seen[$email] = true;
            $items[] = [
                'email' => $email,
                'label' => $label !== '' && ! str_contains($label, '@') ? $label : $email,
            ];
        };

        $add((string) ($message['from'] ?? ''));

        foreach ([...($message['to'] ?? []), ...($message['cc'] ?? [])] as $address) {
            $add((string) $address);
        }

        foreach ($thread as $item) {
            $add((string) ($item['from'] ?? ''));

            foreach ([...($item['to'] ?? []), ...($item['cc'] ?? [])] as $address) {
                $add((string) $address);
            }
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $message
     * @param  list<array<string, mixed>>  $thread
     * @return array{to: string, cc: string}
     */
    private function replyRecipients(string $mailbox, array $message, array $thread): array
    {
        $from = MailboxReplyMetadata::email((string) ($message['from'] ?? ''));
        $others = [];

        foreach ([...($message['to'] ?? []), ...($message['cc'] ?? [])] as $address) {
            $email = MailboxReplyMetadata::email((string) $address);

            if ($email !== '' && $email !== $mailbox && $email !== $from) {
                $others[] = $email;
            }
        }

        foreach ($thread as $item) {
            foreach ([...($item['to'] ?? []), ...($item['cc'] ?? [])] as $address) {
                $email = MailboxReplyMetadata::email((string) $address);

                if ($email !== '' && $email !== $mailbox && $email !== $from) {
                    $others[] = $email;
                }
            }
        }

        $others = array_values(array_unique($others));

        return [
            'to' => $from,
            'cc' => implode(', ', $others),
        ];
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, string>
     */
    private function values(User $user, array $metadata, ?Project $project): array
    {
        $contactName = $this->contactName($metadata['sender']);
        $values = [
            ...$this->renderer->senderValues($user),
            'contact_name' => $contactName,
            'contact_first_name' => explode(' ', $contactName)[0] ?? $contactName,
            'contact_email' => $metadata['sender_email'],
            'project_name' => $project?->name ?: $metadata['project_name'],
            'project_number' => (string) ($project?->project_number ?? ''),
            'current_user_name' => (string) $user->name,
            'user_email' => (string) $user->email,
            'lead_contact_name' => $contactName,
            'lead_job_name' => $metadata['project_name'],
            'lead_email' => $metadata['sender_email'],
            'response_due_date' => $metadata['deadline'],
            'rfq_number' => $metadata['rfq_number'],
            'due_date' => $metadata['deadline'],
        ];

        if ($project instanceof Project) {
            $values = [...$this->projects->values($user, $project), ...$values];
        }

        return array_map(fn (mixed $value): string => trim((string) $value), $values);
    }

    private function project(User $user, string $projectName, string $subject): ?Project
    {
        foreach ([$projectName, $subject] as $phrase) {
            $phrase = trim($phrase);

            if ($phrase === '') {
                continue;
            }

            $match = $this->projects->matches($user, $phrase)->first();

            if ($match instanceof Project) {
                return $match;
            }
        }

        return null;
    }

    private function senderName(User $user, string $mailbox): string
    {
        $name = trim((string) $user->name);

        if ($name !== '') {
            return $name;
        }

        return match ($mailbox) {
            'larryd@gateway-ds.com' => 'Larry Deminski',
            'ricardo@gateway-ds.com' => 'Ricardo Scarpim',
            default => 'Gateway Door Systems',
        };
    }

    private function contactName(string $from): string
    {
        $name = trim(preg_replace('/<[^>]+>/', '', $from) ?? $from);

        return $name !== '' && ! str_contains($name, '@') ? $name : 'there';
    }

    private function replySubject(string $subject): string
    {
        $subject = trim($subject);

        return preg_match('/^\s*re\s*:/i', $subject) === 1 ? $subject : 'RE: '.$subject;
    }

    private function forwardSubject(string $subject): string
    {
        $subject = trim($subject);

        return preg_match('/^\s*fw\s*:/i', $subject) === 1 ? $subject : 'FW: '.$subject;
    }

    /**
     * @param  list<string>  $flags
     */
    private function keptTemplateBody(string $body, string $senderName, array $flags): string
    {
        $html = $this->renderer->toHtml($body);

        if ($this->hasDesignedLayout($html)) {
            return $html;
        }

        return $this->plainDraft($html, $senderName, $flags);
    }

    private function hasDesignedLayout(string $html): bool
    {
        return str_contains($html, 'data-gw-section')
            || str_contains($html, 'data-gateway-mail')
            || preg_match('/<table[\s>]/i', $html) === 1
            || preg_match('/<img\b/i', $html) === 1
            || preg_match('/background(?:-color|-image)?\s*:/i', $html) === 1;
    }

    /**
     * @param  list<string>  $flags
     */
    private function plainDraft(string $body, string $senderName, array $flags): string
    {
        $text = trim($body);

        if ($text === '') {
            $text = '<p>Thank you for the message.</p>';
        }

        if ($flags !== []) {
            $text .= '<p>'.e(implode(' ', $flags)).'</p>';
        }

        if (! str_contains(mb_strtolower(strip_tags($text)), mb_strtolower($senderName))) {
            $text .= '<p>'.e($senderName).'</p>';
        }

        return $text;
    }

    private function line(string $reply, string $label): string
    {
        return preg_match('/^'.$label.':\s*(.+)$/mi', $reply, $match) === 1 ? trim($match[1]) : '';
    }

    /**
     * @param  list<string>  $except
     * @return list<string>
     */
    private function addresses(string $value, string $mailbox, array $except = []): array
    {
        $addresses = [];

        foreach (preg_split('/[,;]+/', $value) ?: [] as $part) {
            $email = MailboxReplyMetadata::email($part);

            if ($email === '' || $email === $mailbox || in_array($email, $except, true) || in_array($email, $addresses, true)) {
                continue;
            }

            $addresses[] = $email;
        }

        return $addresses;
    }

    private function mailbox(User $user): ?string
    {
        $mailbox = strtolower(trim((string) $user->microsoft_mailbox));

        return $mailbox === '' ? null : $mailbox;
    }
}
