<?php

namespace App\Services;

use App\Exceptions\MicrosoftGraphException;
use App\Models\MailboxReplyWatch;
use App\Models\MailboxReplyWatchState;
use App\Models\User;
use App\Support\EmailPlainText;
use App\Support\MailboxReplyFilter;
use App\Support\MailboxReplyFreshness;
use App\Support\MailboxReplyMetadata;
use Illuminate\Support\Carbon;

class MailboxReplyWatcher
{
    private const DRAFTS_PER_POLL = 5;

    public function __construct(
        private MicrosoftGraphMailService $graph,
        private MailboxReplyAssistant $assistant,
    ) {}

    /**
     * @return array{
     *     notice: string,
     *     reconnect: bool,
     *     paused: bool,
     *     items: list<array<string, mixed>>,
     *     templates: list<array{id: int, uuid: string, name: string, subject: string}>
     * }
     */
    public function poll(User $user): array
    {
        $mailbox = $this->mailbox($user);

        if ($mailbox === null) {
            return $this->payload('No Microsoft 365 mailbox is assigned to this account.', [], $user, false, true);
        }

        if (! (bool) config('services.microsoft.read_mail')) {
            return $this->payload(
                'Microsoft 365 mail listing is off in this environment. Open the live mailbox to check unread mail.',
                $this->queue($user, $mailbox),
                $user,
                false,
                true,
            );
        }

        $state = MailboxReplyWatchState::query()->firstOrNew([
            'user_id' => $user->id,
            'mailbox' => $mailbox,
        ]);

        try {
            $this->forgetStale($user, $mailbox);
            $this->collect($user, $mailbox, $state);
            $state->paused_reason = null;
            $state->last_polled_at = now();
            $state->save();
        } catch (MicrosoftGraphException $exception) {
            $reconnect = $this->needsReconnect($exception->getMessage());
            $state->paused_reason = $reconnect ? $exception->getMessage() : null;
            $state->last_polled_at = now();
            $state->save();

            return $this->payload(
                $reconnect
                    ? 'Microsoft 365 needs to be reconnected before the reply watcher can read this mailbox.'
                    : $exception->getMessage(),
                $this->queue($user, $mailbox),
                $user,
                $reconnect,
                $reconnect,
            );
        }

        $items = $this->queue($user, $mailbox);

        return $this->payload(
            $items === []
                ? 'No new inbox messages from today need a reply. Older unread mail was left out.'
                : 'Review each draft. Nothing is sent until you approve it.',
            $items,
            $user,
            false,
            false,
        );
    }

    public function watchFor(User $user, string $encodedId): MailboxReplyWatch
    {
        $mailbox = $this->mailbox($user);
        abort_unless($mailbox !== null, 403);

        $messageId = EmailPlainText::decodeMessageId($encodedId) ?? $encodedId;
        $watch = MailboxReplyWatch::query()
            ->where('user_id', $user->id)
            ->where('mailbox', $mailbox)
            ->where('message_key', hash('sha256', $messageId))
            ->first();

        abort_unless($watch instanceof MailboxReplyWatch, 404);

        return $watch;
    }

    /**
     * @param  array<string, mixed>  $card
     */
    public function rememberCard(MailboxReplyWatch $watch, array $card, string $status): void
    {
        $watch->card = $card;
        $watch->status = $status;
        $watch->template_id = is_numeric($card['template_id'] ?? null) ? (int) $card['template_id'] : $watch->template_id;
        $watch->proposed_template = is_array($card['proposed_template'] ?? null) ? $card['proposed_template'] : null;
        $watch->save();
    }

    private function collect(User $user, string $mailbox, MailboxReplyWatchState $state): void
    {
        $incoming = [];

        if (! is_string($state->delta_token) || $state->delta_token === '') {
            $page = $this->graph->actingAs($user)->listFolder($mailbox, 'inbox', null, 'unread');
            $incoming = is_array($page['messages'] ?? null) ? $page['messages'] : [];
            $delta = $this->graph->actingAs($user)->deltaFolder($mailbox, 'inbox', null);
            $state->delta_token = $delta['deltaLink'];
        } else {
            $delta = $this->graph->actingAs($user)->deltaFolder($mailbox, 'inbox', $state->delta_token);
            $incoming = $delta['messages'];
            $state->delta_token = $delta['deltaLink'] ?: $state->delta_token;
        }

        $backlog = [];
        $seen = [];

        foreach ([...(is_array($state->backlog) ? $state->backlog : []), ...$incoming] as $summary) {
            if (! is_array($summary)) {
                continue;
            }

            $encodedId = (string) ($summary['id'] ?? '');

            if ($encodedId === '' || isset($seen[$encodedId])) {
                continue;
            }

            $seen[$encodedId] = true;

            if (! MailboxReplyFreshness::isFresh($summary['received_at'] ?? null)) {
                continue;
            }

            $backlog[] = $summary;
        }

        $remaining = [];
        $drafted = 0;

        foreach ($backlog as $summary) {
            if (! is_array($summary)) {
                continue;
            }

            if ($drafted >= self::DRAFTS_PER_POLL) {
                $remaining[] = $summary;

                continue;
            }

            if ($this->enqueue($user, $mailbox, $summary, $state)) {
                $drafted++;
            }
        }

        $state->backlog = $remaining;
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    private function enqueue(User $user, string $mailbox, array $summary, MailboxReplyWatchState $state): bool
    {
        $encodedId = (string) ($summary['id'] ?? '');
        $messageId = EmailPlainText::decodeMessageId($encodedId) ?? $encodedId;

        if ($messageId === '') {
            return false;
        }

        $messageKey = hash('sha256', $messageId);
        $existing = MailboxReplyWatch::query()
            ->where('user_id', $user->id)
            ->where('mailbox', $mailbox)
            ->where('message_key', $messageKey)
            ->first();

        if ($existing instanceof MailboxReplyWatch) {
            if ($existing->status === MailboxReplyWatch::SNOOZED && $existing->isActionable()) {
                $existing->status = ($existing->card['proposed_template'] ?? null) ? MailboxReplyWatch::PENDING_TEMPLATE : MailboxReplyWatch::PENDING_APPROVAL;
                $existing->snoozed_until = null;
                $existing->save();

                return true;
            }

            return false;
        }

        if (! MailboxReplyFreshness::isFresh($summary['received_at'] ?? null)) {
            return false;
        }

        if (($summary['is_read'] ?? false) === true && ($summary['flagged'] ?? false) !== true) {
            return false;
        }

        $from = (string) ($summary['from'] ?? '');
        $fromEmail = MailboxReplyMetadata::email($from !== '' ? $from : (string) ($summary['from_email'] ?? ''));

        if ($fromEmail === $mailbox) {
            return false;
        }

        $folder = (string) ($summary['folder'] ?? 'inbox');

        if (in_array($folder, ['sent', 'drafts'], true)) {
            return false;
        }

        $flagged = ($summary['flagged'] ?? false) === true || strcasecmp((string) ($summary['importance'] ?? ''), 'high') === 0;

        if (! $flagged && MailboxReplyFilter::skip($from, (string) ($summary['subject'] ?? ''), (string) ($summary['preview'] ?? ''))) {
            MailboxReplyWatch::query()->create([
                'user_id' => $user->id,
                'mailbox' => $mailbox,
                'message_id' => $messageId,
                'message_key' => $messageKey,
                'conversation_id' => (string) ($summary['conversation_id'] ?? ''),
                'status' => MailboxReplyWatch::SKIPPED,
                'card' => ['id' => $encodedId, 'skipped' => true],
            ]);

            return false;
        }

        $thread = $this->graph->actingAs($user)->conversationThread(
            $mailbox,
            (string) ($summary['conversation_id'] ?? ''),
        );

        if ($this->alreadyHandled($mailbox, $summary, $thread)) {
            MailboxReplyWatch::query()->create([
                'user_id' => $user->id,
                'mailbox' => $mailbox,
                'message_id' => $messageId,
                'message_key' => $messageKey,
                'conversation_id' => (string) ($summary['conversation_id'] ?? ''),
                'status' => MailboxReplyWatch::SKIPPED,
                'card' => ['id' => $encodedId, 'skipped' => true],
            ]);

            return false;
        }

        $card = $this->assistant->draftCard($user, $summary);
        $received = $this->receivedAt($summary['received_at'] ?? null);

        MailboxReplyWatch::query()->create([
            'user_id' => $user->id,
            'mailbox' => $mailbox,
            'message_id' => $messageId,
            'message_key' => $messageKey,
            'conversation_id' => (string) ($summary['conversation_id'] ?? ''),
            'status' => ($card['proposed_template'] ?? null) ? MailboxReplyWatch::PENDING_TEMPLATE : MailboxReplyWatch::PENDING_APPROVAL,
            'template_id' => is_numeric($card['template_id'] ?? null) ? (int) $card['template_id'] : null,
            'proposed_template' => is_array($card['proposed_template'] ?? null) ? $card['proposed_template'] : null,
            'card' => $card,
        ]);

        if ($received !== null && ($state->last_received_at === null || $received->gte($state->last_received_at))) {
            $state->last_received_at = $received;
            $state->last_message_id = $messageId;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $summary
     * @param  list<array<string, mixed>>  $thread
     */
    private function alreadyHandled(string $mailbox, array $summary, array $thread): bool
    {
        $incomingAt = (string) ($summary['received_at'] ?? '');

        foreach ($thread as $item) {
            $from = MailboxReplyMetadata::email((string) ($item['from_email'] ?? $item['from'] ?? ''));
            $folder = (string) ($item['folder'] ?? '');
            $at = (string) ($item['sent_at'] ?? $item['received_at'] ?? '');

            if ($from === $mailbox && ($incomingAt === '' || $at >= $incomingAt)) {
                return true;
            }

            if (in_array($folder, ['sent', 'drafts'], true) && $from === $mailbox) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function queue(User $user, string $mailbox): array
    {
        return MailboxReplyWatch::query()
            ->where('user_id', $user->id)
            ->where('mailbox', $mailbox)
            ->where(function ($query): void {
                $query->whereIn('status', [
                    MailboxReplyWatch::PENDING_APPROVAL,
                    MailboxReplyWatch::PENDING_TEMPLATE,
                    MailboxReplyWatch::DRAFTED,
                ])->orWhere(function ($query): void {
                    $query->where('status', MailboxReplyWatch::SNOOZED)
                        ->where('snoozed_until', '<=', now());
                });
            })
            ->orderBy('id')
            ->get()
            ->filter(function (MailboxReplyWatch $watch): bool {
                $card = is_array($watch->card) ? $watch->card : [];

                return MailboxReplyFreshness::isFresh($card['received_at'] ?? $watch->created_at?->toIso8601String());
            })
            ->map(function (MailboxReplyWatch $watch): array {
                $card = is_array($watch->card) ? $watch->card : [];
                $card['watch_id'] = $watch->id;
                $card['status'] = $watch->status === MailboxReplyWatch::SNOOZED
                    ? (($card['proposed_template'] ?? null) ? MailboxReplyWatch::PENDING_TEMPLATE : MailboxReplyWatch::PENDING_APPROVAL)
                    : $watch->status;
                $card['template_id'] = $watch->template_id;
                $card['proposed_template'] = $watch->proposed_template ?? ($card['proposed_template'] ?? null);

                return $card;
            })
            ->values()
            ->all();
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array{
     *     notice: string,
     *     reconnect: bool,
     *     paused: bool,
     *     items: list<array<string, mixed>>,
     *     templates: list<array{id: int, uuid: string, name: string, subject: string}>
     * }
     */
    private function payload(string $notice, array $items, User $user, bool $reconnect, bool $paused): array
    {
        return [
            'notice' => $notice,
            'reconnect' => $reconnect,
            'paused' => $paused,
            'items' => $items,
            'templates' => $this->assistant->templatesFor($user),
        ];
    }

    private function forgetStale(User $user, string $mailbox): void
    {
        MailboxReplyWatch::query()
            ->where('user_id', $user->id)
            ->where('mailbox', $mailbox)
            ->whereIn('status', [
                MailboxReplyWatch::PENDING_APPROVAL,
                MailboxReplyWatch::PENDING_TEMPLATE,
                MailboxReplyWatch::DRAFTED,
                MailboxReplyWatch::SNOOZED,
            ])
            ->get()
            ->each(function (MailboxReplyWatch $watch): void {
                $card = is_array($watch->card) ? $watch->card : [];
                $received = $card['received_at'] ?? $watch->created_at?->toIso8601String();

                if (MailboxReplyFreshness::isFresh($received)) {
                    return;
                }

                $watch->status = MailboxReplyWatch::SKIPPED;
                $watch->save();
            });
    }

    private function mailbox(User $user): ?string
    {
        $mailbox = strtolower(trim((string) $user->microsoft_mailbox));

        return $mailbox === '' ? null : $mailbox;
    }

    private function needsReconnect(string $message): bool
    {
        $haystack = mb_strtolower($message);

        return str_contains($haystack, 'credentials')
            || str_contains($haystack, 'access')
            || str_contains($haystack, 'denied')
            || str_contains($haystack, 'rejected');
    }

    private function receivedAt(mixed $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
