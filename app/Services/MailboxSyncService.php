<?php

namespace App\Services;

use App\Exceptions\MicrosoftGraphException;
use App\Models\EmailSyncStaging;
use App\Models\MailboxMessage;
use App\Models\MailboxSyncState;
use App\Models\User;
use App\Support\EmailPlainText;
use App\Support\MailHtmlSanitizer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class MailboxSyncService
{
    public function __construct(private MicrosoftGraphMailService $graph) {}

    /**
     * @param  list<array<string, mixed>>  $messages
     */
    public function rememberHeaders(User $user, string $mailbox, string $folder, array $messages, ?string $deltaToken = null): void
    {
        if (! $this->ready()) {
            return;
        }

        $batchId = (string) Str::uuid();
        $now = now();
        $rows = [];
        $seen = [];

        foreach ($messages as $message) {
            if (! is_array($message) || ! is_string($message['id'] ?? null) || $message['id'] === '') {
                continue;
            }

            $graphId = EmailPlainText::decodeMessageId($message['id']) ?? $message['id'];
            $messageKey = hash('sha256', $graphId);

            if (isset($seen[$messageKey])) {
                continue;
            }

            $seen[$messageKey] = true;
            $rows[] = [
                'user_id' => $user->id,
                'mailbox' => $mailbox,
                'folder' => $folder,
                'message_id' => $graphId,
                'message_key' => hash('sha256', $graphId),
                'delta_token' => $deltaToken,
                'batch_id' => $batchId,
                'payload' => json_encode($message),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows === []) {
            return;
        }

        foreach (array_chunk($rows, 50) as $chunk) {
            EmailSyncStaging::query()->insert($chunk);
        }

        $this->mergeStaging($user, $mailbox, $batchId);
    }

    /**
     * @param  list<string>  $graphIds
     */
    public function forgetMessages(User $user, string $mailbox, array $graphIds): void
    {
        if (! $this->ready()) {
            return;
        }

        $keys = array_map(fn (string $id): string => hash('sha256', $id), $graphIds);

        if ($keys === []) {
            return;
        }

        MailboxMessage::query()
            ->where('user_id', $user->id)
            ->where('mailbox', $mailbox)
            ->whereIn('message_key', $keys)
            ->delete();
    }

    public function syncFolder(User $user, string $mailbox, string $folder, bool $full = false): void
    {
        if (! $this->ready()) {
            return;
        }

        $state = MailboxSyncState::query()->firstOrNew([
            'user_id' => $user->id,
            'mailbox' => $mailbox,
            'folder' => $folder,
        ]);

        if ($full) {
            $state->delta_token = null;
        }

        try {
            $delta = $this->graph->actingAs($user)->deltaFolder($mailbox, $folder, $full ? null : $state->delta_token);
        } catch (MicrosoftGraphException $exception) {
            report($exception);

            if ($this->hasCache($user, $mailbox, $folder)) {
                return;
            }

            throw $exception;
        }

        $this->rememberHeaders($user, $mailbox, $folder, $delta['messages'], $delta['deltaLink']);
        $this->forgetMessages($user, $mailbox, $delta['deleted']);

        $state->delta_token = $delta['deltaLink'];
        $state->last_synced_at = now();
        $state->save();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listCached(
        User $user,
        string $mailbox,
        string $folder,
        string $status = 'all',
        string $query = '',
        int $limit = 25,
    ): array {
        if (! $this->ready()) {
            return [];
        }

        $rows = MailboxMessage::query()
            ->where('user_id', $user->id)
            ->where('mailbox', $mailbox)
            ->where('folder', $folder)
            ->when($folder === 'inbox' && $status === 'unread', fn ($builder) => $builder->where('is_read', false))
            ->when($folder === 'inbox' && $status === 'read', fn ($builder) => $builder->where('is_read', true))
            ->when($query !== '', function ($builder) use ($query) {
                $builder->where(function ($inner) use ($query) {
                    $inner->where('subject', 'like', '%'.$query.'%')
                        ->orWhere('preview', 'like', '%'.$query.'%')
                        ->orWhere('sender', 'like', '%'.$query.'%');
                });
            })
            ->orderByDesc('received_at')
            ->limit($limit)
            ->get();

        return $rows->map(fn (MailboxMessage $row): array => $this->listDto($row))->all();
    }

    public function cachedBody(User $user, string $mailbox, string $encodedId, bool $loadImages = false): ?array
    {
        $graphId = EmailPlainText::decodeMessageId($encodedId);

        if ($graphId === null || ! $this->ready()) {
            return null;
        }

        $memoryKey = $this->bodyCacheKey($user, $mailbox, $graphId, $loadImages);
        $cached = Cache::get($memoryKey);

        if (is_array($cached)) {
            return $cached;
        }

        $row = MailboxMessage::query()
            ->where('user_id', $user->id)
            ->where('mailbox', $mailbox)
            ->where('message_key', hash('sha256', $graphId))
            ->first();

        if (! $row instanceof MailboxMessage || $row->body_fetched_at === null) {
            return null;
        }

        $payload = $this->bodyDto($row, $loadImages);
        Cache::put($memoryKey, $payload, 300);

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $message
     */
    public function storeBody(User $user, string $mailbox, string $folder, array $message): void
    {
        $encodedId = (string) ($message['id'] ?? '');
        $graphId = EmailPlainText::decodeMessageId($encodedId);

        if ($graphId === null || ! $this->ready()) {
            return;
        }

        $html = MailHtmlSanitizer::sanitize((string) ($message['html'] ?? ''), true);
        $existing = MailboxMessage::query()
            ->where('user_id', $user->id)
            ->where('mailbox', $mailbox)
            ->where('message_key', hash('sha256', $graphId))
            ->first();
        $from = (string) ($message['from'] ?? '');
        $subject = (string) ($message['subject'] ?? '');

        MailboxMessage::query()->updateOrCreate(
            [
                'user_id' => $user->id,
                'mailbox' => $mailbox,
                'message_key' => hash('sha256', $graphId),
            ],
            [
                'folder' => $folder,
                'message_id' => $graphId,
                'from_name' => (string) (($message['from_name'] ?? '') ?: ($existing?->from_name ?? '')),
                'from_email' => (string) (($message['from_email'] ?? '') ?: ($existing?->from_email ?? '')),
                'subject' => $subject !== '' ? $subject : (string) ($existing?->subject ?? ''),
                'sender' => $from !== '' ? $from : (string) ($existing?->sender ?? ''),
                'preview' => mb_substr((string) ($message['body'] ?? ($existing?->preview ?? '')), 0, 240),
                'recipients' => [
                    'to' => ($message['to'] ?? []) !== [] ? $message['to'] : ($existing?->recipients['to'] ?? []),
                    'cc' => $message['cc'] ?? ($existing?->recipients['cc'] ?? []),
                    'bcc' => $message['bcc'] ?? ($existing?->recipients['bcc'] ?? []),
                ],
                'received_at' => $message['received_at'] ?? null,
                'sent_at' => $message['sent_at'] ?? null,
                'has_attachments' => (bool) ($message['has_attachments'] ?? false),
                'body_text' => (string) ($message['body'] ?? ''),
                'body_html' => $html,
                'attachments' => $message['attachments'] ?? [],
                'images' => $message['images'] ?? [],
                'body_fetched_at' => now(),
            ],
        );

        Cache::forget($this->bodyCacheKey($user, $mailbox, $graphId, false));
        Cache::forget($this->bodyCacheKey($user, $mailbox, $graphId, true));
    }

    /**
     * @param  list<array<string, mixed>>  $messages
     */
    public function prefetchBodies(User $user, string $mailbox, string $folder, array $messages): void
    {
        if (! $this->ready()) {
            return;
        }

        $missing = [];

        foreach ($messages as $message) {
            $encoded = (string) ($message['id'] ?? '');
            $graphId = EmailPlainText::decodeMessageId($encoded);

            if ($graphId === null) {
                continue;
            }

            $row = MailboxMessage::query()
                ->where('user_id', $user->id)
                ->where('mailbox', $mailbox)
                ->where('message_key', hash('sha256', $graphId))
                ->first();

            if (! $row instanceof MailboxMessage || $row->body_fetched_at === null) {
                $missing[] = $graphId;
            }
        }

        if ($missing === []) {
            return;
        }

        try {
            $raw = $this->graph->actingAs($user)->readMessages($mailbox, $missing, $folder === 'drafts');
        } catch (MicrosoftGraphException $exception) {
            report($exception);

            return;
        }

        foreach ($raw as $graphId => $item) {
            $body = is_array($item['body'] ?? null) ? $item['body'] : [];
            $contentType = is_string($body['contentType'] ?? null) ? $body['contentType'] : null;
            $content = is_string($body['content'] ?? null) ? $body['content'] : (string) ($item['bodyPreview'] ?? '');

            $this->storeBody($user, $mailbox, $folder, [
                'id' => EmailPlainText::encodeMessageId($graphId),
                'subject' => (string) ($item['subject'] ?? ''),
                'from' => '',
                'to' => [],
                'cc' => [],
                'bcc' => [],
                'received_at' => $item['receivedDateTime'] ?? null,
                'sent_at' => $item['sentDateTime'] ?? null,
                'html' => strcasecmp((string) $contentType, 'html') === 0 ? $content : '',
                'body' => EmailPlainText::fromGraph($contentType, $content),
                'attachments' => [],
                'images' => [],
                'has_attachments' => ($item['hasAttachments'] ?? false) === true,
            ]);
        }
    }

    public function hasCache(User $user, string $mailbox, string $folder): bool
    {
        return $this->ready() && MailboxMessage::query()
            ->where('user_id', $user->id)
            ->where('mailbox', $mailbox)
            ->where('folder', $folder)
            ->exists();
    }

    private function ready(): bool
    {
        return Schema::hasTable('mailbox_messages')
            && Schema::hasTable('email_sync_staging')
            && Schema::hasTable('mailbox_sync_states');
    }

    private function mergeStaging(User $user, string $mailbox, string $batchId): void
    {
        DB::transaction(function () use ($user, $mailbox, $batchId) {
            $rows = EmailSyncStaging::query()
                ->where('user_id', $user->id)
                ->where('mailbox', $mailbox)
                ->where('batch_id', $batchId)
                ->get();

            foreach ($rows as $row) {
                $payload = is_array($row->payload) ? $row->payload : [];

                MailboxMessage::query()->updateOrCreate(
                    [
                        'user_id' => $user->id,
                        'mailbox' => $mailbox,
                        'message_key' => $row->message_key,
                    ],
                    [
                        'folder' => $row->folder,
                        'message_id' => $row->message_id,
                        'conversation_id' => (string) ($payload['conversation_id'] ?? ''),
                        'from_name' => (string) ($payload['from_name'] ?? ''),
                        'from_email' => (string) ($payload['from_email'] ?? ''),
                        'sender' => (string) ($payload['from'] ?? ''),
                        'subject' => (string) ($payload['subject'] ?? ''),
                        'preview' => (string) ($payload['preview'] ?? ''),
                        'recipients' => ['to' => $payload['to'] ?? []],
                        'received_at' => $payload['received_at'] ?? null,
                        'sent_at' => $payload['sent_at'] ?? null,
                        'is_read' => (bool) ($payload['is_read'] ?? false),
                        'has_attachments' => (bool) ($payload['has_attachments'] ?? false),
                    ],
                );
            }

            EmailSyncStaging::query()
                ->where('user_id', $user->id)
                ->where('mailbox', $mailbox)
                ->where('batch_id', $batchId)
                ->delete();
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function listDto(MailboxMessage $row): array
    {
        return [
            'id' => EmailPlainText::encodeMessageId((string) $row->message_id),
            'conversation_id' => (string) ($row->conversation_id ?? ''),
            'subject' => (string) ($row->subject ?? ''),
            'from' => (string) ($row->sender ?? ''),
            'from_name' => (string) ($row->from_name ?? ''),
            'from_email' => (string) ($row->from_email ?? ''),
            'to' => is_array($row->recipients['to'] ?? null) ? $row->recipients['to'] : [],
            'preview' => (string) ($row->preview ?? ''),
            'received_at' => optional($row->received_at)?->toJSON(),
            'sent_at' => optional($row->sent_at)?->toJSON(),
            'is_read' => (bool) $row->is_read,
            'has_attachments' => (bool) $row->has_attachments,
            'folder' => (string) $row->folder,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function bodyDto(MailboxMessage $row, bool $loadImages): array
    {
        $html = MailHtmlSanitizer::sanitize((string) ($row->body_html ?? ''), $loadImages);
        $recipients = is_array($row->recipients) ? $row->recipients : [];

        return [
            'id' => EmailPlainText::encodeMessageId((string) $row->message_id),
            'subject' => (string) ($row->subject ?? ''),
            'from' => (string) ($row->sender ?? ''),
            'to' => is_array($recipients['to'] ?? null) ? $recipients['to'] : [],
            'cc' => is_array($recipients['cc'] ?? null) ? $recipients['cc'] : [],
            'bcc' => is_array($recipients['bcc'] ?? null) ? $recipients['bcc'] : [],
            'received_at' => optional($row->received_at)?->toJSON(),
            'sent_at' => optional($row->sent_at)?->toJSON(),
            'html' => $html,
            'body' => (string) ($row->body_text ?? ''),
            'images' => $loadImages ? ($row->images ?? []) : [],
            'attachments' => $row->attachments ?? [],
            'has_attachments' => (bool) $row->has_attachments,
            'blocked_images' => MailHtmlSanitizer::hasBlockedImages($html),
            'cached' => true,
        ];
    }

    private function bodyCacheKey(User $user, string $mailbox, string $graphId, bool $loadImages): string
    {
        return 'mailbox-body:'.$user->id.':'.$mailbox.':'.hash('sha256', $graphId).':'.($loadImages ? 'img' : 'safe');
    }
}
