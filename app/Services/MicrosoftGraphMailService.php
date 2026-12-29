<?php

namespace App\Services;

use App\Exceptions\MicrosoftGraphException;
use App\Models\MicrosoftAccount;
use App\Models\User;
use App\Support\EmailPlainText;
use App\Support\MailBounceFilter;
use App\Support\MailSandbox;
use App\Support\MicrosoftAccountLookup;
use App\Support\OutboundMailHtml;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

class MicrosoftGraphMailService
{
    private ?User $actor = null;

    /** Super admin whose saved Microsoft 365 app signs system emails with no signed-in user. */
    private ?User $credentialOwner = null;

    private ?int $requestTimeout = null;

    private ?int $connectTimeout = null;

    private ?string $auditAction = null;

    private ?Model $auditRecord = null;

    private ?string $auditTemplate = null;

    public function actingAs(?User $user): self
    {
        $copy = clone $this;
        $copy->actor = $user;
        $copy->credentialOwner = null;

        return $copy;
    }

    public function regarding(?Model $record, ?string $template = null): self
    {
        $copy = clone $this;
        $copy->auditRecord = $record;
        $copy->auditTemplate = $template;

        return $copy;
    }

    public function withTimeouts(int $requestTimeout, int $connectTimeout): self
    {
        $copy = clone $this;
        $copy->requestTimeout = max(1, $requestTimeout);
        $copy->connectTimeout = max(1, min($connectTimeout, $copy->requestTimeout));

        return $copy;
    }

    public function send(
        string $to,
        string $subject,
        string $html,
        ?string $replyTo = null
    ): void {
        $from = trim((string) config('services.microsoft.mail_from'));

        if ($from === '') {
            throw new MicrosoftGraphException('Microsoft Graph is missing MICROSOFT_MAIL_FROM.');
        }

        $this->sendMessage($from, $to, $subject, $html, 'HTML', $replyTo);
    }

    public function sendFromMailbox(
        string $mailbox,
        string $to,
        string $subject,
        string $html,
        string $fromName = 'Gateway Door Systems',
    ): void {
        $this->actor = null;
        $owner = $this->mailboxOwnerWithSecret($mailbox);

        if ($owner === null) {
            $this->sendMessage($mailbox, $to, $subject, $html, 'HTML', null, [], [], [], 'normal', $fromName);

            return;
        }

        // Use the mailbox owner's saved Microsoft 365 app, then the server settings if that fails.
        $this->credentialOwner = $owner;

        try {
            $this->sendMessage($mailbox, $to, $subject, $html, 'HTML', null, [], [], [], 'normal', $fromName);
        } catch (MicrosoftGraphException $exception) {
            report($exception);
            $this->credentialOwner = null;
            $this->sendMessage($mailbox, $to, $subject, $html, 'HTML', null, [], [], [], 'normal', $fromName);
        } finally {
            $this->credentialOwner = null;
        }
    }

    private function mailboxOwnerWithSecret(string $mailbox): ?User
    {
        return User::query()
            ->whereRaw('lower(microsoft_mailbox) = ?', [strtolower(trim($mailbox))])
            ->get()
            ->first(fn (User $user): bool => $user->isSuperAdmin() && $this->hasSavedSecret($user));
    }

    /**
     * @param  list<array{name: string, contentType: string, bytes: string}>  $attachments
     */
    public function sendText(
        string $mailbox,
        string $to,
        string $subject,
        string $text,
        ?string $replyTo = null,
        array $attachments = []
    ): void {
        $this->sendMessage($mailbox, $to, $subject, $text, 'Text', $replyTo, $attachments);
    }

    /**
     * @param  list<string>  $to
     * @param  list<string>  $cc
     * @param  list<string>  $bcc
     * @param  list<array{name: string, contentType: string, bytes: string}>  $attachments
     */
    public function sendComposed(
        string $mailbox,
        array $to,
        string $subject,
        string $content,
        string $contentType = 'Text',
        array $cc = [],
        array $bcc = [],
        string $importance = 'normal',
        array $attachments = [],
        ?string $fromName = null,
    ): void {
        $this->auditAction = 'send_mailbox_message';

        try {
            $this->sendMessage(
                $mailbox,
                $to,
                $subject,
                $content,
                $contentType,
                null,
                $attachments,
                $cc,
                $bcc,
                $importance,
                $fromName,
            );
        } finally {
            $this->auditAction = null;
        }
    }

    /**
     * @param  list<string>  $to
     * @param  list<string>  $cc
     * @param  list<string>  $bcc
     * @param  list<array{name: string, contentType: string, bytes: string}>  $attachments
     */
    public function saveDraft(
        string $mailbox,
        ?string $draftId,
        array $to,
        string $subject,
        string $content,
        string $contentType,
        array $cc = [],
        array $bcc = [],
        string $importance = 'normal',
        array $attachments = [],
    ): string {
        $mailbox = $this->resolveMailbox($mailbox);
        MailSandbox::assertProductionSender($mailbox);
        $to = MailSandbox::deliverable($to);
        $cc = MailSandbox::deliverable($cc);
        $bcc = MailSandbox::deliverable($bcc);
        $files = $this->attachmentPayload($attachments);
        $subject = trim(preg_replace('/\s+/u', ' ', $subject) ?? $subject);

        if ($subject === '') {
            $subject = '(No subject)';
        }

        if (strcasecmp($contentType, 'HTML') === 0 && trim($content) !== '') {
            $content = OutboundMailHtml::document($content, $subject);
        }

        if (trim($content) === '') {
            $content = '<p></p>';
            $contentType = 'HTML';
        }

        $message = [
            'subject' => $subject,
            'importance' => in_array($importance, ['low', 'high'], true) ? $importance : 'normal',
            'body' => [
                'contentType' => $contentType,
                'content' => $content,
            ],
            'toRecipients' => $this->emailRecipients($to),
            'ccRecipients' => $this->emailRecipients($cc),
            'bccRecipients' => $this->emailRecipients($bcc),
        ];

        if (is_string($draftId) && $draftId !== '') {
            $this->assertGraphId($draftId);
            $response = $this->graph('PATCH', $this->userUrl($mailbox).'/messages/'.rawurlencode($draftId), $message, false);

            if ($response->failed()) {
                throw new MicrosoftGraphException($this->failureMessage($response, false));
            }

            foreach ($files as $file) {
                $attached = $this->graph(
                    'POST',
                    $this->userUrl($mailbox).'/messages/'.rawurlencode($draftId).'/attachments',
                    $file,
                    false,
                );

                if ($attached->failed()) {
                    throw new MicrosoftGraphException($this->failureMessage($attached, false));
                }
            }

            return $draftId;
        }

        if ($files !== []) {
            $message['attachments'] = $files;
        }

        $response = $this->graph('POST', $this->userUrl($mailbox).'/messages', $message, false);

        if ($response->failed()) {
            throw new MicrosoftGraphException($this->failureMessage($response, false));
        }

        $id = $response->json('id');

        if (! is_string($id) || $id === '') {
            throw new MicrosoftGraphException('Microsoft 365 did not keep that draft.');
        }

        return $id;
    }

    public function sendSavedDraft(string $mailbox, string $draftId): void
    {
        $this->auditAction = 'send_mailbox_message';

        try {
            $mailbox = $this->resolveMailbox($mailbox);
            $this->assertGraphId($draftId);

            try {
                $response = $this->graph(
                    'POST',
                    $this->userUrl($mailbox).'/messages/'.rawurlencode($draftId).'/send',
                    null,
                    true,
                );
            } catch (ConnectionException) {
                throw new MicrosoftGraphException(
                    'Microsoft 365 did not confirm the message. It was not sent again.'
                );
            }

            if ($response->failed()) {
                throw new MicrosoftGraphException($this->failureMessage($response, true));
            }

            try {
                $this->auditSend($mailbox);
            } catch (\Throwable $exception) {
                report($exception);
            }
        } finally {
            $this->auditAction = null;
        }
    }

    /**
     * @return array{messages: list<array<string, mixed>>, nextLink: ?string}
     */
    public function listFolder(
        string $mailbox,
        string $folder,
        ?string $nextUrl = null,
        string $status = 'all',
        string $query = '',
    ): array {
        if (! $this->readsRemoteMail()) {
            return ['messages' => [], 'nextLink' => null];
        }

        $filtering = $this->filtersReadState($folder, $status, $query);
        $url = $nextUrl ?? $this->folderUrl($mailbox, $folder, $status, $query);

        if ($nextUrl !== null) {
            app(MicrosoftGraphPageCursor::class)->assertLink($nextUrl, $mailbox, $folder);
        }

        if ($filtering) {
            return $this->listByReadState(
                $mailbox,
                $folder,
                $status,
                $url,
                $nextUrl === null || $this->urlFiltersReadState($url),
            );
        }

        $response = $this->graph('GET', $url, null, false);

        if ($response->failed()) {
            throw new MicrosoftGraphException($this->failureMessage($response, false));
        }

        return $this->pageMessages($response, $folder);
    }

    /**
     * @return array{messages: list<array<string, mixed>>, nextLink: ?string}
     */
    private function pageMessages(Response $response, string $folder): array
    {
        $payload = $response->json();
        $next = is_array($payload) ? ($payload['@odata.nextLink'] ?? null) : null;

        return [
            'messages' => $this->visibleMessages($response->json('value') ?? [], $folder),
            'nextLink' => is_string($next) && $next !== '' ? $next : null,
        ];
    }

    /**
     * Microsoft 365 rejects isRead filters on large mailboxes. Walk the inbox
     * and keep the matching messages so they can still be opened.
     *
     * @return array{messages: list<array<string, mixed>>, nextLink: ?string}
     */
    private function listByReadState(
        string $mailbox,
        string $folder,
        string $status,
        string $url,
        bool $graphFiltered = false,
    ): array {
        $wantRead = $status === 'read';
        $messages = [];
        $pages = 0;
        $next = null;
        $seen = [];

        while ($url !== '' && count($messages) < 25 && $pages < 40) {
            if (isset($seen[$url])) {
                break;
            }

            $seen[$url] = true;
            $pages++;
            app(MicrosoftGraphPageCursor::class)->assertLink($url, $mailbox, $folder);
            $response = $this->graph('GET', $url, null, false);

            if ($response->failed()) {
                if ($graphFiltered && $pages === 1 && $messages === [] && $this->readFilterRejected($response)) {
                    $graphFiltered = false;
                    $url = $this->folderUrl($mailbox, $folder);
                    $seen = [];
                    $pages = 0;

                    continue;
                }

                throw new MicrosoftGraphException($this->failureMessage($response, false));
            }

            if ($graphFiltered && $this->pageIgnoredReadFilter($response, $status)) {
                $graphFiltered = false;
                $url = $this->folderUrl($mailbox, $folder);
                $messages = [];
                $seen = [];
                $pages = 0;

                continue;
            }

            foreach ($this->visibleMessages($response->json('value') ?? [], $folder, $wantRead) as $message) {
                $messages[] = $message;

                if (count($messages) >= 25) {
                    break;
                }
            }

            $payload = $response->json();
            $candidate = is_array($payload) ? ($payload['@odata.nextLink'] ?? null) : null;
            $next = is_string($candidate) && $candidate !== '' && $candidate !== $url && ! isset($seen[$candidate])
                ? $candidate
                : null;
            $url = $next ?? '';
        }

        usort($messages, function (array $left, array $right): int {
            return strcmp((string) ($right['received_at'] ?? ''), (string) ($left['received_at'] ?? ''));
        });

        return [
            'messages' => $messages,
            'nextLink' => $pages >= 40 || count($messages) >= 25 ? $next : null,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function visibleMessages(mixed $items, string $folder, ?bool $wantRead = null): array
    {
        if (! is_array($items)) {
            return [];
        }

        $messages = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            if ($wantRead !== null && (($item['isRead'] ?? false) === true) !== $wantRead) {
                continue;
            }

            $summary = $this->summary($item, $folder);

            if ($folder === 'inbox' && MailBounceFilter::isBounce((string) $summary['from'], (string) $summary['subject'])) {
                continue;
            }

            $messages[] = $summary;
        }

        return $messages;
    }

    private function filtersReadState(string $folder, string $status, string $query): bool
    {
        return $folder === 'inbox' && trim($query) === '' && in_array($status, ['read', 'unread'], true);
    }

    private function readFilterRejected(Response $response): bool
    {
        return $response->status() === 400;
    }

    private function pageIgnoredReadFilter(Response $response, string $status): bool
    {
        $wantRead = $status === 'read';

        foreach ($response->json('value') ?? [] as $item) {
            if (! is_array($item)) {
                continue;
            }

            if ((($item['isRead'] ?? false) === true) !== $wantRead) {
                return true;
            }
        }

        return false;
    }

    private function urlFiltersReadState(string $url): bool
    {
        $query = [];
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $filter = strtolower((string) ($query['$filter'] ?? ''));

        return str_contains($filter, 'isread');
    }

    public function unreadInboxCount(string $mailbox): int
    {
        if (! $this->readsRemoteMail()) {
            return 0;
        }

        $url = $this->userUrl($mailbox).'/mailFolders/inbox?'.http_build_query([
            '$select' => 'unreadItemCount',
        ]);

        $response = $this->graph('GET', $url, null, false);

        if ($response->failed()) {
            throw new MicrosoftGraphException($this->failureMessage($response, false));
        }

        return max(0, (int) $response->json('unreadItemCount'));
    }

    /**
     * Bounce notices hidden from the inbox.
     *
     * Unread blocked notices are counted across every unread inbox message so
     * they can be removed from Microsoft's folder total. The disclosed total
     * stays the blocked notices in the latest 100 messages.
     *
     * @return array{unread: int, total: int}
     */
    public function bounceStats(string $mailbox, int $graphUnread = 0): array
    {
        if (! $this->readsRemoteMail()) {
            return ['unread' => 0, 'total' => 0];
        }

        try {
            $unread = $this->countInboxMessages(
                $mailbox,
                [
                    '$select' => 'subject,from,isRead',
                    '$filter' => 'isRead eq false',
                    '$top' => 100,
                ],
                fn (array $item): bool => $this->isUnreadBounce($item),
                30,
            );
        } catch (MicrosoftGraphException) {
            $unread = $this->countUnreadBouncesByDate($mailbox, $graphUnread);
        }

        return [
            'unread' => $unread,
            'total' => $this->countInboxMessages(
                $mailbox,
                [
                    '$select' => 'subject,from',
                    '$orderby' => 'receivedDateTime desc',
                    '$top' => 100,
                ],
                fn (array $item): bool => MailBounceFilter::isBounce(
                    $this->address($item['from'] ?? null),
                    (string) ($item['subject'] ?? ''),
                ),
                1,
            ),
        ];
    }

    /**
     * @param  array<string, scalar>  $params
     * @param  callable(array<string, mixed>): bool  $matches
     */
    private function countInboxMessages(string $mailbox, array $params, callable $matches, int $maxPages): int
    {
        $url = $this->userUrl($mailbox).'/mailFolders/inbox/messages?'.http_build_query($params);
        $found = 0;
        $pages = 0;

        while (is_string($url) && $url !== '') {
            $pages++;

            if ($pages > $maxPages) {
                break;
            }

            $response = $this->graph('GET', $url, null, false);

            if ($response->failed()) {
                throw new MicrosoftGraphException($this->failureMessage($response, false));
            }

            foreach ($response->json('value') ?? [] as $item) {
                if (! is_array($item)) {
                    continue;
                }

                if (array_key_exists('$filter', $params) && ($item['isRead'] ?? false) === true) {
                    throw new MicrosoftGraphException('Microsoft 365 did not apply the unread filter.');
                }

                if ($matches($item)) {
                    $found++;
                }
            }

            $payload = $response->json();
            $next = is_array($payload) ? ($payload['@odata.nextLink'] ?? null) : null;
            $url = is_string($next) && str_starts_with($next, 'https://graph.microsoft.com/') ? $next : null;
        }

        return $found;
    }

    private function countUnreadBouncesByDate(string $mailbox, int $graphUnread): int
    {
        if ($graphUnread < 1) {
            return 0;
        }

        $url = $this->userUrl($mailbox).'/mailFolders/inbox/messages?'.http_build_query([
            '$select' => 'subject,from,isRead',
            '$orderby' => 'receivedDateTime desc',
            '$top' => 100,
        ]);
        $blocked = 0;
        $seenUnread = 0;
        $pages = 0;

        while (is_string($url) && $url !== '' && $seenUnread < $graphUnread) {
            $pages++;

            if ($pages > 30) {
                break;
            }

            $response = $this->graph('GET', $url, null, false);

            if ($response->failed()) {
                throw new MicrosoftGraphException($this->failureMessage($response, false));
            }

            foreach ($response->json('value') ?? [] as $item) {
                if (! is_array($item) || ($item['isRead'] ?? false) === true) {
                    continue;
                }

                $seenUnread++;

                if ($this->isUnreadBounce($item)) {
                    $blocked++;
                }

                if ($seenUnread >= $graphUnread) {
                    break;
                }
            }

            $payload = $response->json();
            $next = is_array($payload) ? ($payload['@odata.nextLink'] ?? null) : null;
            $url = is_string($next) && str_starts_with($next, 'https://graph.microsoft.com/') ? $next : null;
        }

        return $blocked;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function isUnreadBounce(array $item): bool
    {
        if (($item['isRead'] ?? false) === true) {
            return false;
        }

        return MailBounceFilter::isBounce(
            $this->address($item['from'] ?? null),
            (string) ($item['subject'] ?? ''),
        );
    }

    /**
     * Timestamps of every message received (inbox) or sent (sent items) since
     * the given moment. Bounce notices are skipped so the counts match the
     * inbox the user actually sees. Paging stops at $limit messages.
     *
     * @param  'inbox'|'sent'  $folder
     * @return array{timestamps: list<string>, truncated: bool}
     */
    public function messageTimestamps(string $mailbox, string $folder, DateTimeInterface $since, int $limit = 2000): array
    {
        if (! $this->readsRemoteMail()) {
            return ['timestamps' => [], 'truncated' => false];
        }

        $isSent = $folder === 'sent';
        $field = $isSent ? 'sentDateTime' : 'receivedDateTime';
        $graphFolder = $isSent ? 'sentitems' : 'inbox';
        $sinceUtc = CarbonImmutable::instance($since)->utc()->format('Y-m-d\TH:i:s\Z');

        $url = $this->userUrl($mailbox)."/mailFolders/{$graphFolder}/messages?".http_build_query([
            '$select' => $isSent ? $field : $field.',from,subject',
            '$filter' => "{$field} ge {$sinceUtc}",
            '$orderby' => "{$field} desc",
            '$top' => 250,
        ]);

        $timestamps = [];
        $seen = 0;

        while (is_string($url) && $url !== '') {
            $response = $this->graph('GET', $url, null, false);

            if ($response->failed()) {
                throw new MicrosoftGraphException($this->failureMessage($response, false));
            }

            foreach ($response->json('value') ?? [] as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $seen++;
                $stamp = $item[$field] ?? null;

                if (! is_string($stamp) || $stamp === '') {
                    continue;
                }

                if (! $isSent && MailBounceFilter::isBounce($this->address($item['from'] ?? null), (string) ($item['subject'] ?? ''))) {
                    continue;
                }

                $timestamps[] = $stamp;
            }

            $next = $response->json('@odata.nextLink');

            if ($seen >= $limit) {
                return ['timestamps' => $timestamps, 'truncated' => is_string($next) && $next !== ''];
            }

            $url = is_string($next) && str_starts_with($next, 'https://graph.microsoft.com/') ? $next : null;
        }

        return ['timestamps' => $timestamps, 'truncated' => false];
    }

    /**
     * @return list<array{id: string, subject: string, from: string, preview: string}>
     */
    public function recentUnread(string $mailbox): array
    {
        if (! $this->readsRemoteMail()) {
            return [];
        }

        $select = 'id,subject,from,receivedDateTime,bodyPreview,isRead';

        try {
            return $this->collectUnreadMessages($mailbox, [
                '$select' => $select,
                '$filter' => 'isRead eq false',
                '$top' => 25,
            ], true);
        } catch (MicrosoftGraphException) {
            return $this->collectUnreadMessages($mailbox, [
                '$select' => $select,
                '$orderby' => 'receivedDateTime desc',
                '$top' => 25,
            ], false);
        }
    }

    /**
     * @param  array<string, scalar>  $params
     * @return list<array{id: string, subject: string, from: string, preview: string}>
     */
    private function collectUnreadMessages(string $mailbox, array $params, bool $requireUnread): array
    {
        $url = $this->userUrl($mailbox).'/mailFolders/inbox/messages?'.http_build_query($params);
        $messages = [];
        $pages = 0;
        $seen = [];

        while (is_string($url) && $url !== '' && count($messages) < 25 && $pages < 8) {
            if (isset($seen[$url])) {
                break;
            }

            $seen[$url] = true;
            $pages++;
            $response = $this->graph('GET', $url, null, false);

            if ($response->failed()) {
                throw new MicrosoftGraphException($this->failureMessage($response, false));
            }

            foreach ($response->json('value') ?? [] as $item) {
                if (! is_array($item)) {
                    continue;
                }

                if ($requireUnread && ($item['isRead'] ?? false) === true) {
                    throw new MicrosoftGraphException('Microsoft 365 did not apply the unread filter.');
                }

                if (($item['isRead'] ?? false) === true) {
                    continue;
                }

                $summary = $this->summary($item, 'inbox');

                if (MailBounceFilter::isBounce((string) $summary['from'], (string) $summary['subject'])) {
                    continue;
                }

                $messages[] = [
                    'id' => (string) $summary['id'],
                    'subject' => (string) $summary['subject'],
                    'from' => (string) $summary['from'],
                    'preview' => (string) $summary['preview'],
                    'received_at' => $summary['received_at'],
                ];

                if (count($messages) >= 25) {
                    break;
                }
            }

            $payload = $response->json();
            $next = is_array($payload) ? ($payload['@odata.nextLink'] ?? null) : null;
            $url = is_string($next) && str_starts_with($next, 'https://graph.microsoft.com/') && ! isset($seen[$next])
                ? $next
                : null;
        }

        usort($messages, function (array $left, array $right): int {
            return strcmp((string) ($right['received_at'] ?? ''), (string) ($left['received_at'] ?? ''));
        });

        return array_map(static function (array $message): array {
            unset($message['received_at']);

            return $message;
        }, $messages);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function conversationThread(string $mailbox, string $conversationId): array
    {
        if (! $this->readsRemoteMail() || trim($conversationId) === '') {
            return [];
        }

        $escaped = str_replace("'", "''", $conversationId);
        $url = $this->userUrl($mailbox).'/messages?'.http_build_query([
            '$select' => 'id,conversationId,subject,from,toRecipients,ccRecipients,receivedDateTime,sentDateTime,bodyPreview,isRead,hasAttachments',
            '$filter' => "conversationId eq '{$escaped}'",
            '$top' => 12,
        ]);

        try {
            $response = $this->graph('GET', $url, null, false);
        } catch (MicrosoftGraphException) {
            return [];
        }

        if ($response->failed()) {
            return [];
        }

        $messages = [];

        foreach ($response->json('value') ?? [] as $item) {
            if (! is_array($item)) {
                continue;
            }

            $summary = $this->summary($item, 'inbox');
            $summary['cc'] = $this->addresses($item['ccRecipients'] ?? []);
            $messages[] = $summary;
        }

        usort($messages, function (array $left, array $right): int {
            return strcmp((string) ($left['received_at'] ?? $left['sent_at'] ?? ''), (string) ($right['received_at'] ?? $right['sent_at'] ?? ''));
        });

        return $messages;
    }

    /**
     * @return array<string, mixed>
     */
    public function readMessage(string $mailbox, string $messageId, bool $keepHtml = false, bool $embedAttachments = true): array
    {
        $this->guardRemoteRead();

        $query = http_build_query([
            '$select' => 'id,conversationId,subject,from,toRecipients,ccRecipients,bccRecipients,receivedDateTime,sentDateTime,body,bodyPreview,hasAttachments,isDraft',
        ]);
        $url = $this->userUrl($mailbox).'/messages/'.rawurlencode($messageId).'?'.$query;

        $response = $this->graph('GET', $url, null, false, ! $keepHtml);

        if ($response->failed() && $response->status() !== 404) {
            $fallback = http_build_query([
                '$select' => 'id,subject,from,toRecipients,receivedDateTime,sentDateTime,body,bodyPreview,hasAttachments',
            ]);
            $response = $this->graph('GET', $this->userUrl($mailbox).'/messages/'.rawurlencode($messageId).'?'.$fallback, null, false, ! $keepHtml);
        }

        if ($response->status() === 404) {
            throw new MicrosoftGraphException('Microsoft 365 could not find that message.');
        }

        if ($response->failed()) {
            throw new MicrosoftGraphException($this->failureMessage($response, false));
        }

        $item = $response->json();

        if (! is_array($item)) {
            throw new MicrosoftGraphException('Microsoft 365 returned an unreadable message.');
        }

        $body = is_array($item['body'] ?? null) ? $item['body'] : [];
        $contentType = is_string($body['contentType'] ?? null) ? $body['contentType'] : null;
        $content = is_string($body['content'] ?? null) ? $body['content'] : (string) ($item['bodyPreview'] ?? '');
        $graphId = (string) ($item['id'] ?? $messageId);
        $presented = $embedAttachments
            ? $this->presentAttachments($mailbox, $graphId)
            : $this->listAttachmentMetadata($mailbox, $graphId);

        return [
            'id' => EmailPlainText::encodeMessageId($graphId),
            'conversation_id' => (string) ($item['conversationId'] ?? ''),
            'subject' => (string) ($item['subject'] ?? ''),
            'from' => $this->address($item['from'] ?? null),
            'to' => $this->addresses($item['toRecipients'] ?? []),
            'cc' => $this->addresses($item['ccRecipients'] ?? []),
            'bcc' => $this->addresses($item['bccRecipients'] ?? []),
            'received_at' => $item['receivedDateTime'] ?? null,
            'sent_at' => $item['sentDateTime'] ?? null,
            'is_draft' => ($item['isDraft'] ?? false) === true,
            'html' => strcasecmp((string) $contentType, 'html') === 0 ? $content : '',
            'body' => EmailPlainText::fromGraph(
                $contentType,
                $content,
            ),
            'images' => $presented['images'],
            'attachments' => $presented['attachments'],
            'has_attachments' => ($item['hasAttachments'] ?? false) === true || $presented['attachments'] !== [] || $presented['images'] !== [],
        ];
    }

    /**
     * @return array{messages: list<array<string, mixed>>, deleted: list<string>, deltaLink: ?string}
     */
    public function deltaFolder(string $mailbox, string $folder, ?string $deltaLink = null): array
    {
        $this->guardRemoteRead();

        $graphFolder = match ($folder) {
            'sent' => 'sentitems',
            'archive' => 'archive',
            'drafts' => 'drafts',
            default => 'inbox',
        };
        if (is_string($deltaLink) && $deltaLink !== '' && ! str_starts_with($deltaLink, 'https://graph.microsoft.com/')) {
            throw new MicrosoftGraphException('Microsoft 365 returned an unreadable mailbox page.');
        }

        $url = is_string($deltaLink) && $deltaLink !== ''
            ? $deltaLink
            : $this->userUrl($mailbox)."/mailFolders/{$graphFolder}/messages/delta?".http_build_query([
                '$select' => 'id,conversationId,subject,from,toRecipients,receivedDateTime,sentDateTime,bodyPreview,isRead,hasAttachments,flag,importance',
                '$top' => 50,
            ]);

        $messages = [];
        $deleted = [];
        $pages = 0;
        $nextDelta = null;

        while (is_string($url) && $url !== '' && $pages < 12) {
            $pages++;
            $response = $this->graph('GET', $url, null, false);

            if ($response->failed()) {
                throw new MicrosoftGraphException($this->failureMessage($response, false));
            }

            foreach ($response->json('value') ?? [] as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $id = (string) ($item['id'] ?? '');

                if ($id === '') {
                    continue;
                }

                if (isset($item['@removed'])) {
                    $deleted[] = $id;

                    continue;
                }

                $messages[] = $this->summary($item, $folder);
            }

            $payload = $response->json();
            $delta = is_array($payload) ? ($payload['@odata.deltaLink'] ?? null) : null;
            $next = is_array($payload) ? ($payload['@odata.nextLink'] ?? null) : null;
            $nextDelta = is_string($delta) && $delta !== '' ? $delta : $nextDelta;
            $url = is_string($next) && $next !== '' ? $next : '';
        }

        return [
            'messages' => $messages,
            'deleted' => $deleted,
            'deltaLink' => $nextDelta,
        ];
    }

    /**
     * Fetch several message bodies in Graph $batch chunks of 20.
     *
     * @param  list<string>  $messageIds
     * @return array<string, array<string, mixed>>
     */
    public function readMessages(string $mailbox, array $messageIds, bool $keepHtml = false): array
    {
        $this->guardRemoteRead();
        $found = [];

        foreach (array_chunk(array_values(array_unique($messageIds)), 20) as $chunk) {
            $requests = [];

            foreach ($chunk as $index => $messageId) {
                $this->assertGraphId($messageId);
                $requests[] = [
                    'id' => (string) ($index + 1),
                    'method' => 'GET',
                    'url' => '/users/'.rawurlencode($mailbox).'/messages/'.rawurlencode($messageId)
                        .'?$select=id,subject,from,toRecipients,ccRecipients,bccRecipients,receivedDateTime,sentDateTime,body,bodyPreview,hasAttachments,isDraft',
                    'headers' => $keepHtml ? [] : ['Prefer' => 'outlook.body-content-type="text"'],
                ];
            }

            $batch = $this->graph('POST', 'https://graph.microsoft.com/v1.0/$batch', ['requests' => $requests], false);

            if ($batch->failed()) {
                throw new MicrosoftGraphException($this->failureMessage($batch, false));
            }

            foreach ($batch->json('responses') ?? [] as $result) {
                if (! is_array($result) || (int) ($result['status'] ?? 500) >= 400) {
                    continue;
                }

                $item = $result['body'] ?? null;
                $requestId = (int) ($result['id'] ?? 0);

                if (! is_array($item) || $requestId < 1 || ! isset($chunk[$requestId - 1])) {
                    continue;
                }

                $found[$chunk[$requestId - 1]] = $item;
            }
        }

        return $found;
    }

    /**
     * @return array{bytes: string, name: string, contentType: string, inline: bool}
     */
    public function readAttachment(string $mailbox, string $messageId, string $attachmentId): array
    {
        $this->guardRemoteRead();
        $this->assertGraphId($messageId);
        $this->assertGraphId($attachmentId);

        $url = $this->userUrl($mailbox).'/messages/'.rawurlencode($messageId)
            .'/attachments/'.rawurlencode($attachmentId);
        $response = $this->graph('GET', $url, null, false);

        if ($response->status() === 404) {
            throw new MicrosoftGraphException('Microsoft 365 could not find that attachment.');
        }

        if ($response->failed()) {
            throw new MicrosoftGraphException($this->failureMessage($response, false));
        }

        $item = $response->json();

        if (! is_array($item) || ! $this->isFileAttachment($item)) {
            throw new MicrosoftGraphException('Microsoft 365 could not find that attachment.');
        }

        $encoded = preg_replace('/\s+/', '', (string) ($item['contentBytes'] ?? '')) ?? '';
        $bytes = base64_decode($encoded, true);

        if (! is_string($bytes) || $bytes === '' || strlen($bytes) > 8 * 1024 * 1024) {
            throw new MicrosoftGraphException('That attachment is too large to open here.');
        }

        $imageType = $this->imageType($bytes);
        $pdf = $imageType === null && str_starts_with($bytes, '%PDF-');

        return [
            'bytes' => $bytes,
            'name' => $this->attachmentName($item),
            'contentType' => $imageType ?? ($pdf ? 'application/pdf' : 'application/octet-stream'),
            'inline' => $imageType !== null || $pdf,
        ];
    }

    /**
     * @return array{images: list<array{name: string, src: string}>, attachments: list<array{id: string, name: string, content_type: string, size: int, image: bool}>}
     */
    public function listAttachmentMetadata(string $mailbox, string $messageId): array
    {
        $attachments = [];

        foreach ($this->attachmentItems($mailbox, $messageId, false) as $item) {
            $summary = $this->attachmentSummary($item);

            if ($summary !== null && count($attachments) < 20) {
                $attachments[] = $summary;
            }
        }

        return [
            'images' => [],
            'attachments' => $attachments,
        ];
    }

    /**
     * @return array{images: list<array{name: string, src: string}>, attachments: list<array{id: string, name: string, content_type: string, size: int, image: bool}>}
     */
    private function presentAttachments(string $mailbox, string $messageId): array
    {
        $images = [];
        $attachments = [];

        foreach ($this->attachmentItems($mailbox, $messageId) as $item) {
            $image = count($images) < 8 ? $this->inlineImage($item) : null;

            if ($image !== null) {
                $images[] = $image;
            }

            $summary = $this->attachmentSummary($item);

            if ($summary !== null && count($attachments) < 20) {
                $attachments[] = $summary;
            }
        }

        return [
            'images' => $images,
            'attachments' => $attachments,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function attachmentItems(string $mailbox, string $messageId, bool $includeBytes = true): array
    {
        $url = $this->userUrl($mailbox).'/messages/'.rawurlencode($messageId).'/attachments';

        if (! $includeBytes) {
            $url .= '?'.http_build_query([
                '$select' => 'id,name,contentType,size,isInline,contentId',
            ]);
        }

        try {
            $response = $this->graph('GET', $url, null, false);
        } catch (MicrosoftGraphException) {
            return [];
        }

        if ($response->failed()) {
            return [];
        }

        $items = $response->json('value');

        if (! is_array($items)) {
            return [];
        }

        return array_values(array_filter(
            array_slice($items, 0, 30),
            fn (mixed $item): bool => is_array($item),
        ));
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{name: string, src: string}|null
     */
    private function inlineImage(array $item): ?array
    {
        $contentId = trim((string) ($item['contentId'] ?? ''));
        $inline = ($item['isInline'] ?? false) === true;

        if ($contentId === '' && ! $inline) {
            return null;
        }

        $type = strtolower(trim((string) ($item['contentType'] ?? '')));
        $allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

        if (! in_array($type, $allowed, true)) {
            return null;
        }

        $size = (int) ($item['size'] ?? 0);

        if ($size > 500000) {
            return null;
        }

        $bytes = preg_replace('/\s+/', '', (string) ($item['contentBytes'] ?? '')) ?? '';

        if ($bytes === '' || strlen($bytes) > 700000 || preg_match('#^[A-Za-z0-9+/=]+$#', $bytes) !== 1) {
            return null;
        }

        $name = trim(strip_tags((string) ($item['name'] ?? 'Image')));

        if ($name === '') {
            $name = 'Image';
        }

        return [
            'name' => mb_substr($name, 0, 120),
            'src' => 'data:'.$type.';base64,'.preg_replace('/\s+/', '', $bytes),
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{id: string, name: string, content_type: string, size: int, image: bool}|null
     */
    private function attachmentSummary(array $item): ?array
    {
        if (! $this->isFileAttachment($item)) {
            return null;
        }

        $id = trim((string) ($item['id'] ?? ''));
        $token = $id === '' ? '' : EmailPlainText::encodeMessageId($id);

        if ($token === '' || EmailPlainText::decodeMessageId($token) !== $id) {
            return null;
        }

        $type = strtolower(trim((string) ($item['contentType'] ?? 'application/octet-stream')));

        if (preg_match('#^[a-z0-9.+-]+/[a-z0-9.+-]+$#', $type) !== 1) {
            $type = 'application/octet-stream';
        }

        return [
            'id' => $token,
            'name' => $this->attachmentName($item),
            'content_type' => $type,
            'size' => max(0, (int) ($item['size'] ?? 0)),
            'image' => str_starts_with($type, 'image/') && ! str_contains($type, 'svg'),
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function isFileAttachment(array $item): bool
    {
        $type = strtolower((string) ($item['@odata.type'] ?? ''));

        return $type === '' || str_ends_with($type, 'fileattachment');
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function attachmentName(array $item): string
    {
        $name = basename(str_replace('\\', '/', trim(strip_tags((string) ($item['name'] ?? 'Attachment')))));
        $name = preg_replace('/[^\p{L}\p{N}._ -]/u', '', $name) ?? '';
        $name = trim($name, ". \t");

        return mb_substr($name !== '' ? $name : 'Attachment', 0, 120);
    }

    private function imageType(string $bytes): ?string
    {
        if (str_starts_with($bytes, "\xFF\xD8\xFF")) {
            return 'image/jpeg';
        }

        if (str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
            return 'image/png';
        }

        if (str_starts_with($bytes, 'GIF87a') || str_starts_with($bytes, 'GIF89a')) {
            return 'image/gif';
        }

        if (strlen($bytes) >= 12 && str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP') {
            return 'image/webp';
        }

        return null;
    }

    private function assertGraphId(string $id): void
    {
        if ($id === '' || strlen($id) > 3000 || preg_match('/[\x00-\x1F]/', $id) === 1
            || str_contains($id, '\\') || str_contains($id, '..')) {
            throw new MicrosoftGraphException('Microsoft 365 could not find that attachment.');
        }
    }

    public function markRead(string $mailbox, string $messageId): void
    {
        $this->setRead($mailbox, $messageId, true);
    }

    public function setRead(string $mailbox, string $messageId, bool $isRead): void
    {
        $url = $this->userUrl($mailbox).'/messages/'.rawurlencode($messageId);
        $response = $this->graph('PATCH', $url, ['isRead' => $isRead], false);

        if ($response->failed()) {
            throw new MicrosoftGraphException($this->failureMessage($response, false));
        }
    }

    /**
     * @return list<string> Message IDs that must be tracked locally because Graph denied write access.
     */
    public function setAllInboxRead(string $mailbox, bool $isRead): array
    {
        if (! $this->readsRemoteMail()) {
            return [];
        }

        $folder = $this->graph(
            'GET',
            $this->userUrl($mailbox).'/mailFolders/inbox?$select=id',
            null,
            false,
        );

        if ($folder->failed()) {
            if (in_array($folder->status(), [403, 404, 405], true)) {
                return $this->setInboxMessagesReadInBatches($mailbox, 'inbox', $isRead);
            }

            throw new MicrosoftGraphException($this->failureMessage($folder, false));
        }

        $folderId = $folder->json('id');

        if (! is_string($folderId) || $folderId === '') {
            throw new MicrosoftGraphException('Microsoft 365 could not identify the Inbox folder.');
        }

        $url = 'https://graph.microsoft.com/beta/users/'.rawurlencode($mailbox)
            .'/mailFolders/'.rawurlencode($folderId).'/updateAllMessagesReadState';
        $response = $this->graph('POST', $url, [
            'isRead' => $isRead,
            'suppressReadReceipts' => true,
        ], false);

        if (in_array($response->status(), [403, 404, 405], true)) {
            return $this->setInboxMessagesReadInBatches($mailbox, $folderId, $isRead);
        }

        if ($response->failed()) {
            throw new MicrosoftGraphException($this->failureMessage($response, false));
        }

        return [];
    }

    /**
     * @return list<string>
     */
    private function setInboxMessagesReadInBatches(string $mailbox, string $folderId, bool $isRead): array
    {
        $query = http_build_query([
            '$select' => 'id',
            '$filter' => 'isRead eq '.($isRead ? 'false' : 'true'),
            '$top' => 100,
        ]);
        $url = $this->userUrl($mailbox).'/mailFolders/'.rawurlencode($folderId).'/messages?'.$query;
        $page = 0;
        $localMessageIds = [];
        $writesDenied = false;

        while ($url !== null) {
            $page++;

            if ($page > 100) {
                throw new MicrosoftGraphException('Microsoft 365 returned too many Inbox pages to update safely.');
            }

            $response = $this->graph('GET', $url, null, false);

            if ($response->failed()) {
                throw new MicrosoftGraphException($this->failureMessage($response, false));
            }

            $messageIds = collect($response->json('value') ?? [])
                ->filter(fn ($item): bool => is_array($item) && is_string($item['id'] ?? null) && $item['id'] !== '')
                ->map(fn (array $item): string => $item['id'])
                ->values()
                ->all();

            foreach (array_chunk($messageIds, 20) as $chunk) {
                if ($writesDenied) {
                    array_push($localMessageIds, ...$chunk);

                    continue;
                }

                $requests = [];

                foreach ($chunk as $index => $messageId) {
                    $requests[] = [
                        'id' => (string) ($index + 1),
                        'method' => 'PATCH',
                        'url' => '/users/'.rawurlencode($mailbox).'/messages/'.rawurlencode($messageId),
                        'headers' => ['Content-Type' => 'application/json'],
                        'body' => ['isRead' => $isRead],
                    ];
                }

                $batch = $this->graph(
                    'POST',
                    'https://graph.microsoft.com/v1.0/$batch',
                    ['requests' => $requests],
                    false,
                );

                if ($batch->failed()) {
                    if (in_array($batch->status(), [403, 405], true)) {
                        array_push($localMessageIds, ...$chunk);
                        $writesDenied = true;

                        continue;
                    }

                    throw new MicrosoftGraphException($this->failureMessage($batch, false));
                }

                $results = $batch->json('responses');

                if (! is_array($results)) {
                    throw new MicrosoftGraphException('Microsoft 365 returned an unreadable bulk update response.');
                }

                foreach ($results as $result) {
                    $status = is_array($result) ? (int) ($result['status'] ?? 500) : 500;

                    if ($status === 403 || $status === 405) {
                        $requestId = is_array($result) ? (int) ($result['id'] ?? 0) : 0;

                        if ($requestId > 0 && isset($chunk[$requestId - 1])) {
                            $localMessageIds[] = $chunk[$requestId - 1];
                        }

                        continue;
                    }

                    if ($status >= 400 && $status !== 404) {
                        throw new MicrosoftGraphException(
                            'Microsoft Graph bulk update failed: HTTP '.$status,
                        );
                    }
                }
            }

            $next = $response->json('@odata.nextLink');
            $url = is_string($next) && str_starts_with($next, 'https://graph.microsoft.com/')
                ? $next
                : null;
        }

        return array_values(array_unique($localMessageIds));
    }

    public function moveMessage(string $mailbox, string $messageId, string $destination): void
    {
        $url = $this->userUrl($mailbox).'/messages/'.rawurlencode($messageId).'/move';
        $response = $this->graph('POST', $url, [
            'destinationId' => $destination,
        ], false);

        if ($response->failed()) {
            throw new MicrosoftGraphException($this->failureMessage($response, false));
        }
    }

    /**
     * @param  string|list<string>  $to
     * @param  list<array{name: string, contentType: string, bytes: string}>  $attachments
     * @param  list<string>  $cc
     * @param  list<string>  $bcc
     */
    private function sendMessage(
        string $mailbox,
        string|array $to,
        string $subject,
        string $content,
        string $contentType,
        ?string $replyTo,
        array $attachments = [],
        array $cc = [],
        array $bcc = [],
        string $importance = 'normal',
        ?string $fromName = null,
    ): void {
        $mailbox = $this->resolveMailbox($mailbox);
        MailSandbox::assertProductionSender($mailbox);
        $to = MailSandbox::deliverable(is_array($to) ? $to : [$to]);
        $cc = MailSandbox::deliverable($cc);
        $bcc = MailSandbox::deliverable($bcc);

        if ($to === []) {
            return;
        }

        $files = $this->attachmentPayload($attachments);
        $subject = trim(preg_replace('/\s+/u', ' ', $subject) ?? $subject);

        if (strcasecmp($contentType, 'HTML') === 0) {
            $content = OutboundMailHtml::document($content, $subject);
        }

        $replyAddress = is_string($replyTo) && trim($replyTo) !== '' ? trim($replyTo) : $mailbox;

        $message = [
            'subject' => $subject,
            'body' => [
                'contentType' => $contentType,
                'content' => $content,
            ],
            'toRecipients' => $this->emailRecipients($to),
            'replyTo' => [
                [
                    'emailAddress' => [
                        'address' => strtolower($replyAddress),
                    ],
                ],
            ],
        ];

        if (is_string($fromName) && trim($fromName) !== '') {
            $message['from'] = [
                'emailAddress' => [
                    'address' => $mailbox,
                    'name' => trim($fromName),
                ],
            ];
        }

        if ($cc !== []) {
            $message['ccRecipients'] = $this->emailRecipients($cc);
        }

        if ($bcc !== []) {
            $message['bccRecipients'] = $this->emailRecipients($bcc);
        }

        if (in_array($importance, ['low', 'high'], true)) {
            $message['importance'] = $importance;
        }

        if ($files !== []) {
            $message['attachments'] = $files;
        }

        try {
            $response = $this->graph('POST', $this->userUrl($mailbox).'/sendMail', [
                'message' => $message,
                'saveToSentItems' => true,
            ], true);
        } catch (ConnectionException) {
            throw new MicrosoftGraphException(
                'Microsoft 365 did not confirm the message. It was not sent again.'
            );
        }

        if ($response->failed()) {
            throw new MicrosoftGraphException($this->failureMessage($response, true));
        }

        try {
            $recipients = array_merge($to, $cc, $bcc);
            $this->auditSend($mailbox, $recipients, $subject);
        } catch (\Throwable $exception) {
            report($exception);
        } finally {
            $this->auditAction = null;
        }
    }

    /**
     * @param  list<string>  $addresses
     * @return list<array{emailAddress: array{address: string}}>
     */
    private function emailRecipients(array $addresses): array
    {
        $recipients = [];

        foreach ($addresses as $address) {
            $address = strtolower(trim($address));

            if ($address === '') {
                continue;
            }

            $recipients[] = [
                'emailAddress' => [
                    'address' => $address,
                ],
            ];
        }

        return $recipients;
    }

    /**
     * @param  list<array{name: string, contentType: string, bytes: string}>  $attachments
     * @return list<array<string, string>>
     */
    private function attachmentPayload(array $attachments): array
    {
        $files = [];
        $bytes = 0;

        foreach ($attachments as $attachment) {
            $contents = $attachment['bytes'];
            $bytes += strlen($contents);

            if ($bytes > 3_500_000) {
                throw new MicrosoftGraphException('The quotation PDF is too large to email.');
            }

            $name = basename(str_replace('\\', '/', $attachment['name']));
            $name = preg_replace('/[^A-Za-z0-9._-]+/', '-', $name) ?: 'quotation.pdf';

            $file = [
                '@odata.type' => '#microsoft.graph.fileAttachment',
                'name' => $name,
                'contentType' => $attachment['contentType'],
                'contentBytes' => base64_encode($contents),
            ];

            if (($attachment['inline'] ?? false) === true && is_string($attachment['contentId'] ?? null)) {
                $file['isInline'] = true;
                $file['contentId'] = $attachment['contentId'];
            }

            $files[] = $file;
        }

        return $files;
    }

    private function readsRemoteMail(): bool
    {
        return (bool) config('services.microsoft.read_mail');
    }

    private function guardRemoteRead(): void
    {
        if (! $this->readsRemoteMail()) {
            throw new MicrosoftGraphException('Microsoft 365 mail is only read in production.');
        }
    }

    private function emptyReadResponse(): Response
    {
        return new Response(new \GuzzleHttp\Psr7\Response(
            200,
            ['Content-Type' => 'application/json'],
            '{"value":[]}',
        ));
    }

    private function graph(string $method, string $url, ?array $body, bool $sending, bool $preferText = true): Response
    {
        if (strtoupper($method) === 'GET' && ! $this->readsRemoteMail()) {
            return $this->emptyReadResponse();
        }

        $attempt = 0;

        while (true) {
            $this->assertCircuitClosed($sending);

            $pending = Http::withToken($this->accessToken($sending))
                ->acceptJson()
                ->timeout($this->requestTimeout())
                ->connectTimeout($this->connectTimeout());

            if ($method === 'GET' && $preferText) {
                $pending = $pending->withHeaders([
                    'Prefer' => 'outlook.body-content-type="text"',
                ]);
            }

            try {
                $response = match ($method) {
                    'GET' => $pending->get($url),
                    'PATCH' => $pending->patch($url, $body ?? []),
                    default => $body === null ? $pending->post($url) : $pending->post($url, $body),
                };
            } catch (ConnectionException $exception) {
                $this->openCircuit();

                throw new MicrosoftGraphException($this->unavailableMessage($sending));
            }

            if ($response->status() === 401 && $attempt === 0) {
                $this->forgetAccessToken();
                $attempt++;

                continue;
            }

            if ($response->status() === 429) {
                $retryAfter = max(1, min(60, (int) $response->header('Retry-After')));
                $this->openCircuit($retryAfter);

                throw new MicrosoftGraphException(
                    $sending
                        ? 'Microsoft 365 is limiting requests. The message was not sent.'
                        : 'Microsoft 365 is limiting requests. Try again in a moment.',
                );
            }

            if (in_array($response->status(), [502, 503, 504], true)) {
                $this->openCircuit();

                throw new MicrosoftGraphException($this->unavailableMessage($sending));
            }

            return $response;
        }
    }

    private function accessToken(bool $sending): string
    {
        $cached = Cache::get($this->tokenCacheKey());

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        [$tenantId, $clientId, $clientSecret] = $this->credentials();

        try {
            $response = Http::asForm()
                ->acceptJson()
                ->timeout($this->requestTimeout())
                ->connectTimeout($this->connectTimeout())
                ->post(
                    "https://login.microsoftonline.com/{$tenantId}/oauth2/v2.0/token",
                    [
                        'client_id' => $clientId,
                        'client_secret' => $clientSecret,
                        'scope' => 'https://graph.microsoft.com/.default',
                        'grant_type' => 'client_credentials',
                    ]
                );
        } catch (ConnectionException) {
            $this->openCircuit();

            throw new MicrosoftGraphException($this->unavailableMessage($sending));
        }

        if (in_array($response->status(), [502, 503, 504], true)) {
            $this->openCircuit();

            throw new MicrosoftGraphException($this->unavailableMessage($sending));
        }

        if ($response->failed()) {
            $fallback = $this->serverCredentials();

            if ($response->status() === 401 && $fallback !== null && $fallback !== [$tenantId, $clientId, $clientSecret]) {
                return $this->requestAccessToken($fallback[0], $fallback[1], $fallback[2], $sending);
            }

            throw new MicrosoftGraphException($this->authenticationFailedMessage($response));
        }

        $token = trim((string) $response->json('access_token'));

        if ($token === '') {
            throw new MicrosoftGraphException('Microsoft authentication failed: no access token was returned.');
        }

        $expiresIn = (int) $response->json('expires_in', 3600);
        $ttl = $expiresIn - 120;

        if ($ttl < 30) {
            $ttl = max(1, $expiresIn - 15);
        }

        Cache::put($this->tokenCacheKey(), $token, $ttl);

        return $token;
    }

    private function requestTimeout(): int
    {
        return $this->requestTimeout
            ?? max(1, (int) config('services.microsoft.request_timeout', 20));
    }

    private function connectTimeout(): int
    {
        $configured = $this->connectTimeout
            ?? max(1, (int) config('services.microsoft.connect_timeout', 10));

        return min($configured, $this->requestTimeout());
    }

    private function assertCircuitClosed(bool $sending): void
    {
        if (Cache::has($this->circuitCacheKey())) {
            throw new MicrosoftGraphException($this->unavailableMessage($sending));
        }
    }

    private function openCircuit(?int $seconds = null): void
    {
        $seconds ??= max(15, (int) config('services.microsoft.circuit_breaker_seconds', 60));
        Cache::put($this->circuitCacheKey(), true, $seconds);
    }

    private function circuitCacheKey(): string
    {
        return 'microsoft-graph:circuit:'.hash('sha256', implode('|', [
            (string) config('services.microsoft.tenant_id'),
            (string) config('services.microsoft.client_id'),
        ]));
    }

    private function unavailableMessage(bool $sending): string
    {
        return $sending
            ? 'Microsoft 365 did not confirm the message. It was not sent again.'
            : 'Microsoft 365 is temporarily unavailable. Other features are still available.';
    }

    public function forgetAccessToken(): void
    {
        Cache::forget($this->tokenCacheKey());
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function credentials(): array
    {
        $server = $this->serverCredentials();
        $tenantId = $server[0] ?? trim((string) config('services.microsoft.tenant_id'));
        $clientId = $server[1] ?? trim((string) config('services.microsoft.client_id'));
        $clientSecret = $server[2] ?? '';
        $catalog = $this->catalogCredentials();

        if ($catalog !== null) {
            return $catalog;
        }

        $credentialUser = $this->credentialUser();

        if ($credentialUser?->isSuperAdmin()) {
            $ownSecret = MicrosoftAccountLookup::usableSecret($credentialUser->microsoft_client_secret);

            if ($ownSecret !== '') {
                $tenantId = trim((string) ($credentialUser->microsoft_tenant_id ?: $tenantId));
                $clientId = trim((string) ($credentialUser->microsoft_client_id ?: $clientId));
                $clientSecret = $ownSecret;
            }
        }

        if ($tenantId === '' || $clientId === '' || $clientSecret === '') {
            throw new MicrosoftGraphException(
                'Microsoft Graph is missing MICROSOFT_TENANT_ID, MICROSOFT_CLIENT_ID, or MICROSOFT_CLIENT_SECRET in the Forge Environment.'
            );
        }

        if (MicrosoftAccountLookup::looksLikeSecretId($clientSecret)) {
            throw new MicrosoftGraphException(
                'MICROSOFT_CLIENT_SECRET is the Secret ID. Use the Secret Value from Azure (it usually contains ~).'
            );
        }

        return [$tenantId, $clientId, $clientSecret];
    }

    /**
     * @return array{0: string, 1: string, 2: string}|null
     */
    private function catalogCredentials(): ?array
    {
        if (! Schema::hasTable('microsoft_accounts')) {
            return null;
        }

        $mailbox = strtolower(trim((string) ($this->credentialUser()?->microsoft_mailbox ?: $this->actor?->microsoft_mailbox ?: '')));

        if ($mailbox === '') {
            return null;
        }

        $account = MicrosoftAccount::query()
            ->where(function ($query) use ($mailbox): void {
                $query->whereRaw('LOWER(username) = ?', [$mailbox])
                    ->orWhereRaw('LOWER(COALESCE(mailbox, \'\')) = ?', [$mailbox]);
            })
            ->first();

        if (! $account instanceof MicrosoftAccount) {
            return null;
        }

        $tenantId = trim((string) $account->tenant_id);
        $clientId = trim((string) $account->client_id);
        $clientSecret = MicrosoftAccountLookup::usableSecret($account->client_secret);

        if ($tenantId === '' || $clientId === '' || $clientSecret === '') {
            return null;
        }

        return [$tenantId, $clientId, $clientSecret];
    }

    /**
     * @return array{0: string, 1: string, 2: string}|null
     */
    private function serverCredentials(): ?array
    {
        $tenantId = trim((string) config('services.microsoft.tenant_id'));
        $clientId = trim((string) config('services.microsoft.client_id'));
        $clientSecret = MicrosoftAccountLookup::usableSecret(config('services.microsoft.client_secret'));

        if ($tenantId === '' || $clientId === '' || $clientSecret === '') {
            return null;
        }

        return [$tenantId, $clientId, $clientSecret];
    }

    private function requestAccessToken(string $tenantId, string $clientId, string $clientSecret, bool $sending): string
    {
        try {
            $response = Http::asForm()
                ->acceptJson()
                ->timeout($this->requestTimeout())
                ->connectTimeout($this->connectTimeout())
                ->post(
                    "https://login.microsoftonline.com/{$tenantId}/oauth2/v2.0/token",
                    [
                        'client_id' => $clientId,
                        'client_secret' => $clientSecret,
                        'scope' => 'https://graph.microsoft.com/.default',
                        'grant_type' => 'client_credentials',
                    ]
                );
        } catch (ConnectionException) {
            $this->openCircuit();

            throw new MicrosoftGraphException($this->unavailableMessage($sending));
        }

        if (in_array($response->status(), [502, 503, 504], true)) {
            $this->openCircuit();

            throw new MicrosoftGraphException($this->unavailableMessage($sending));
        }

        if ($response->failed()) {
            throw new MicrosoftGraphException($this->authenticationFailedMessage($response));
        }

        $token = trim((string) $response->json('access_token'));

        if ($token === '') {
            throw new MicrosoftGraphException('Microsoft authentication failed: no access token was returned.');
        }

        $expiresIn = (int) $response->json('expires_in', 3600);
        $ttl = $expiresIn - 120;

        if ($ttl < 30) {
            $ttl = max(1, $expiresIn - 15);
        }

        Cache::put('microsoft-graph:token:'.hash('sha256', $tenantId.'|'.$clientId.'|'.$clientSecret), $token, $ttl);

        return $token;
    }

    private function authenticationFailedMessage(Response $response): string
    {
        if ($response->status() === 401) {
            return 'Microsoft 365 rejected the application secret. Save the Secret Value from Azure, not the Secret ID.';
        }

        return 'Microsoft authentication failed: HTTP '.$response->status().' '.$this->safeDetail($response);
    }

    /**
     * User mail is sent only from the signed-in account's saved mailbox.
     * A mailbox argument is ignored once an account is attached, so a browser
     * payload cannot choose Larry's address or the contact-form sender.
     */
    private function resolveMailbox(string $requested): string
    {
        if (! $this->actor instanceof User) {
            $mailbox = strtolower(trim($requested));

            if ($mailbox === '') {
                throw new MicrosoftGraphException('Microsoft Graph is missing MICROSOFT_MAIL_FROM.');
            }

            return $mailbox;
        }

        $fresh = User::query()->find($this->actor->getAuthIdentifier());
        $mailbox = strtolower(trim((string) ($fresh->microsoft_mailbox ?? '')));

        if ($mailbox === '' || filter_var($mailbox, FILTER_VALIDATE_EMAIL) === false) {
            throw new MicrosoftGraphException('This account has no Microsoft 365 mailbox assigned.');
        }

        $this->actor = $fresh;

        return $mailbox;
    }

    /**
     * @param  list<string>  $recipients
     */
    private function auditSend(string $mailbox, array $recipients = [], string $subject = ''): void
    {
        $effective = $this->actor instanceof User
            ? $this->actor
            : ($this->credentialOwner instanceof User ? $this->credentialOwner : null);
        $action = $this->auditAction ?? 'sent email';

        app(UserActivityLogger::class)->logEmail(
            actor: $effective,
            recipients: $recipients,
            subjectLine: $subject,
            template: $this->auditTemplate,
            record: $this->auditRecord ?? ($action === 'send_mailbox_message' ? $effective : null),
            metadata: array_filter([
                'mailbox' => $mailbox,
                'effective_user_id' => $effective?->id,
            ], fn (mixed $value): bool => $value !== null && $value !== ''),
            action: $action,
        );
    }

    /**
     * A super admin with a saved secret uses that app. While the master account
     * is signed in as someone who has not saved an app secret, the master's app
     * is used so that person's mailbox can still be opened.
     */
    private function credentialUser(): ?User
    {
        $actor = $this->actor;

        if ($actor === null && $this->credentialOwner !== null) {
            return $this->credentialOwner;
        }

        if ($this->hasSavedSecret($actor)) {
            return $actor;
        }

        $impersonatorId = session('impersonator_id');

        if (! is_numeric($impersonatorId)) {
            return $actor;
        }

        $master = User::query()->find((int) $impersonatorId);

        if ($master?->isMaster() && $this->hasSavedSecret($master)) {
            return $master;
        }

        return $actor;
    }

    private function hasSavedSecret(?User $user): bool
    {
        return MicrosoftAccountLookup::usableSecret($user?->microsoft_client_secret) !== '';
    }

    private function tokenCacheKey(): string
    {
        [$tenantId, $clientId, $clientSecret] = $this->credentials();

        return 'microsoft-graph:token:'.hash('sha256', $tenantId.'|'.$clientId.'|'.$clientSecret);
    }

    private function failureMessage(Response $response, bool $sending): string
    {
        $status = $response->status();

        if ($sending && in_array($status, [408, 429, 500, 502, 503, 504], true)) {
            return 'Microsoft 365 did not confirm the message. It was not sent again.';
        }

        return match ($status) {
            401 => 'Microsoft 365 rejected the application credentials.',
            403 => $this->accessDeniedMessage($response),
            404 => 'Microsoft 365 could not find that mailbox or message.',
            429 => 'Microsoft 365 is limiting requests. Try again in a moment.',
            default => 'Microsoft Graph request failed: HTTP '.$status.' '.$this->safeDetail($response),
        };
    }

    private function accessDeniedMessage(Response $response): string
    {
        $code = $response->json('error.code');
        $code = is_string($code) ? preg_replace('/[^A-Za-z0-9_]/', '', $code) ?? '' : '';

        if ($code === '') {
            return 'Microsoft 365 denied access to this mailbox.';
        }

        return 'Microsoft 365 denied access to this mailbox ('.$code.').';
    }

    private function safeDetail(Response $response): string
    {
        $detail = $response->json('error_description')
            ?? $response->json('error.message')
            ?? $response->json('error.code')
            ?? '';

        if (! is_string($detail)) {
            $detail = '';
        }

        $detail = preg_replace('/access_token[^,\s"]*/i', '[redacted]', $detail) ?? '';
        $detail = preg_replace('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[redacted-email]', $detail) ?? '';
        $detail = preg_replace('/<[^>]+>/', '', $detail) ?? '';

        return trim(mb_substr($detail, 0, 180));
    }

    private function folderUrl(string $mailbox, string $folder, string $status = 'all', string $query = ''): string
    {
        $graphFolder = match ($folder) {
            'sent' => 'sentitems',
            'archive' => 'archive',
            'drafts' => 'drafts',
            default => 'inbox',
        };
        $order = match ($folder) {
            'sent' => 'sentDateTime desc',
            'drafts' => 'lastModifiedDateTime desc',
            default => 'receivedDateTime desc',
        };
        $search = $this->searchExpression($query);
        $parameters = [
            '$select' => 'id,conversationId,subject,from,toRecipients,receivedDateTime,sentDateTime,lastModifiedDateTime,bodyPreview,isRead,hasAttachments',
            '$top' => 25,
        ];

        if ($search !== null) {
            $parameters['$search'] = '"'.$search.'"';
        } else {
            $parameters['$orderby'] = $order;

            if ($folder === 'inbox' && in_array($status, ['read', 'unread'], true)) {
                unset($parameters['$orderby']);
                $parameters['$filter'] = 'isRead eq '.($status === 'read' ? 'true' : 'false');
            }
        }

        return $this->userUrl($mailbox)."/mailFolders/{$graphFolder}/messages?".http_build_query($parameters);
    }

    private function searchExpression(string $query): ?string
    {
        $query = trim(preg_replace('/\s+/u', ' ', $query) ?? '');
        $query = str_replace(['"', '\\'], '', $query);
        $query = trim($query);

        if ($query === '') {
            return null;
        }

        return mb_substr($query, 0, 80);
    }

    private function userUrl(string $mailbox): string
    {
        return 'https://graph.microsoft.com/v1.0/users/'.rawurlencode($mailbox);
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function summary(array $item, string $folder): array
    {
        $fromEmail = is_array($item['from'] ?? null)
            ? (string) (($item['from']['emailAddress']['address'] ?? '') ?: '')
            : '';
        $fromName = is_array($item['from'] ?? null)
            ? (string) (($item['from']['emailAddress']['name'] ?? '') ?: '')
            : '';

        return [
            'id' => EmailPlainText::encodeMessageId((string) ($item['id'] ?? '')),
            'conversation_id' => (string) ($item['conversationId'] ?? ''),
            'subject' => (string) ($item['subject'] ?? ''),
            'from' => $this->address($item['from'] ?? null),
            'from_name' => $fromName,
            'from_email' => $fromEmail,
            'to' => $this->addresses($item['toRecipients'] ?? []),
            'preview' => EmailPlainText::fromGraph('text', (string) ($item['bodyPreview'] ?? '')),
            'received_at' => $item['receivedDateTime'] ?? null,
            'sent_at' => $item['sentDateTime'] ?? null,
            'is_read' => (bool) ($item['isRead'] ?? false),
            'has_attachments' => ($item['hasAttachments'] ?? false) === true,
            'flagged' => (($item['flag']['flagStatus'] ?? '') === 'flagged'),
            'importance' => (string) ($item['importance'] ?? 'normal'),
            'folder' => $folder,
        ];
    }

    /**
     * @return list<string>
     */
    private function addresses(mixed $recipients): array
    {
        if (! is_array($recipients)) {
            return [];
        }

        $addresses = [];

        foreach ($recipients as $recipient) {
            $address = $this->address($recipient);

            if ($address !== '') {
                $addresses[] = $address;
            }
        }

        return $addresses;
    }

    private function address(mixed $recipient): string
    {
        if (! is_array($recipient)) {
            return '';
        }

        $email = $recipient['emailAddress']['address'] ?? null;
        $name = $recipient['emailAddress']['name'] ?? null;

        if (! is_string($email) || $email === '') {
            return '';
        }

        if (is_string($name) && $name !== '' && strcasecmp($name, $email) !== 0) {
            return $name.' <'.$email.'>';
        }

        return $email;
    }
}
