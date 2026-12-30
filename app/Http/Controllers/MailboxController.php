<?php

namespace App\Http\Controllers;

use App\Exceptions\MicrosoftGraphException;
use App\Models\ContactDirectory\EmailTemplate;
use App\Models\Lead;
use App\Models\LeadRequestItem;
use App\Models\MailSavedRecipient;
use App\Models\Project;
use App\Models\User;
use App\Services\ContactDirectory\EmailTemplateRenderer;
use App\Services\MailboxStateService;
use App\Services\MailboxSyncService;
use App\Services\MicrosoftGraphMailService;
use App\Services\MicrosoftGraphPageCursor;
use App\Services\UserActivityLogger;
use App\Support\EmailPlainText;
use App\Support\MailAuthentication;
use App\Support\MailBounceFilter;
use App\Support\MailboxComposition;
use App\Support\MailHtmlSanitizer;
use App\Support\MailStationery;
use App\Support\ProjectAccess;
use App\Support\ProjectEmailContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\HeaderUtils;

class MailboxController extends Controller
{
    public function index(
        Request $request,
        MicrosoftGraphMailService $graph,
        MicrosoftGraphPageCursor $cursors,
        MailboxStateService $states,
        MailboxSyncService $sync,
    ): Response {
        $user = $this->effectiveUser($request->user());
        $mailbox = $this->mailbox($user?->microsoft_mailbox);
        $folder = $this->folder($request->query('folder'));
        $status = $this->status($folder, $request->query('status', $request->query('filter')));
        $query = $this->searchQuery($request->query('q'));
        $messageToken = $request->query('message');

        $savedRecipients = $this->savedRecipients($user);

        if ($mailbox === null || ! $user instanceof User) {
            abort_if(is_string($messageToken) && $messageToken !== '', 403);
            abort_if(is_string($request->query('cursor')) && $request->query('cursor') !== '', 403);

            return Inertia::render('Email/Index', $this->props(
                null,
                $folder,
                [],
                null,
                null,
                null,
                $savedRecipients,
                $user,
                status: $status,
                query: $query,
            ));
        }

        $cursor = $request->query('cursor');

        $graphError = null;
        $page = ['messages' => [], 'nextLink' => null];

        try {
            $nextUrl = is_string($cursor) && $cursor !== ''
                ? $cursors->resolve($user->id, $mailbox, $folder, $cursor, $status, $query)
                : null;
            $page = $graph->actingAs($user)->listFolder($mailbox, $folder, $nextUrl, $status, $query);

            try {
                $sync->rememberHeaders($user, $mailbox, $folder, $page['messages']);
            } catch (\Throwable $exception) {
                report($exception);
            }
        } catch (MicrosoftGraphException $exception) {
            $graphError = $exception->getMessage();

            if ($sync->hasCache($user, $mailbox, $folder) && (! is_string($cursor) || $cursor === '')) {
                $page = [
                    'messages' => $sync->listCached($user, $mailbox, $folder, $status, $query),
                    'nextLink' => null,
                ];
            } else {
                return Inertia::render('Email/Index', $this->props(
                    $mailbox,
                    $folder,
                    [],
                    null,
                    null,
                    $graphError,
                    $savedRecipients,
                    $user,
                    $this->unreadTotal($user, $mailbox, $graph, $states),
                    status: $status,
                    query: $query,
                ));
            }
        }

        $message = null;
        $messageError = null;

        if (is_string($messageToken) && $messageToken !== '') {
            $messageId = EmailPlainText::decodeMessageId($messageToken);
            abort_if($messageId === null, 404);

            try {
                $message = $this->openMessage($user, $mailbox, $folder, $messageToken, $messageId, $graph, $sync, true);

                if ($folder === 'inbox') {
                    $states->markRead(
                        $user,
                        $mailbox,
                        $messageId,
                        true,
                        $graph->actingAs($user),
                        $states->summaryFor($page['messages'], $messageToken),
                    );
                    Cache::forget($this->unreadCacheKey($user, $mailbox));
                }
            } catch (MicrosoftGraphException $exception) {
                $messageError = $exception->getMessage();
            } catch (\Throwable $exception) {
                report($exception);
                $messageError = 'That message could not be opened.';
            }
        }

        $messages = $states->applyToList($user, $mailbox, $folder, $page['messages']);

        if ($folder === 'inbox') {
            $messages = array_values(array_filter(
                $messages,
                fn (mixed $message): bool => is_array($message)
                    && ! MailBounceFilter::isBounce((string) ($message['from'] ?? ''), (string) ($message['subject'] ?? '')),
            ));
        }

        if ($folder === 'inbox' && in_array($status, ['read', 'unread'], true)) {
            $wantRead = $status === 'read';
            $messages = array_values(array_filter(
                $messages,
                fn (mixed $message): bool => is_array($message) && ((bool) ($message['is_read'] ?? false)) === $wantRead,
            ));
        }

        if ($folder === 'inbox') {
            Cache::forget($this->unreadCacheKey($user, $mailbox));
        }

        try {
            $nextCursor = $cursors->store($user->id, $mailbox, $folder, $page['nextLink'], $status, $query);
        } catch (MicrosoftGraphException $exception) {
            report($exception);
            $nextCursor = null;
        }

        return Inertia::render('Email/Index', $this->props(
            $mailbox,
            $folder,
            $messages,
            $nextCursor,
            $message,
            $messageError ?? $graphError,
            $savedRecipients,
            $user,
            $this->unreadFloor($folder, $messages, $this->unreadTotal($user, $mailbox, $graph, $states)),
            $folder === 'inbox' ? $this->unreadSnapshot($user, $mailbox, $graph, $states)['blocked'] : 0,
            $status,
            $query,
        ));
    }

    public function showMessage(
        Request $request,
        MicrosoftGraphMailService $graph,
        MailboxStateService $states,
        MailboxSyncService $sync,
        string $message,
    ): JsonResponse {
        $user = $this->effectiveUser($request->user());
        $mailbox = $this->mailbox($user?->microsoft_mailbox);
        $folder = $this->folder($request->query('folder'));
        $messageId = EmailPlainText::decodeMessageId($message);
        abort_unless($user instanceof User && $mailbox !== null, 403);
        abort_if($messageId === null, 404);

        $loadImages = $request->boolean('images');

        try {
            $payload = $this->openMessage($user, $mailbox, $folder, $message, $messageId, $graph, $sync, false, $loadImages);
        } catch (MicrosoftGraphException $exception) {
            return response()->json(['error' => $exception->getMessage()], 422);
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json(['error' => 'That message could not be opened.'], 422);
        }

        if ($folder === 'inbox') {
            $states->markRead($user, $mailbox, $messageId, true, $graph->actingAs($user));
            Cache::forget($this->unreadCacheKey($user, $mailbox));
        }

        $neighbors = $request->query('prefetch');

        if (is_string($neighbors) && $neighbors !== '') {
            $ids = array_values(array_filter(array_map('trim', explode(',', $neighbors))));
            $headers = [];

            foreach ($ids as $encoded) {
                if (EmailPlainText::decodeMessageId($encoded) !== null) {
                    $headers[] = ['id' => $encoded];
                }
            }

            $sync->prefetchBodies($user, $mailbox, $folder, $headers);
        }

        return response()->json($payload);
    }

    public function sync(
        Request $request,
        MailboxSyncService $sync,
        MicrosoftGraphMailService $graph,
        MailboxStateService $states,
    ): JsonResponse {
        $user = $this->effectiveUser($request->user());
        $mailbox = $this->mailbox($user?->microsoft_mailbox);
        $folder = $this->folder($request->input('folder', $request->query('folder')));
        abort_unless($user instanceof User && $mailbox !== null, 403);

        $full = $request->boolean('full');

        try {
            $sync->syncFolder($user, $mailbox, $folder, $full);
        } catch (MicrosoftGraphException $exception) {
            if ($sync->hasCache($user, $mailbox, $folder)) {
                return response()->json([
                    'messages' => $states->applyToList(
                        $user,
                        $mailbox,
                        $folder,
                        $sync->listCached($user, $mailbox, $folder),
                    ),
                    'cached' => true,
                    'error' => $exception->getMessage(),
                ]);
            }

            return response()->json(['error' => $exception->getMessage()], 422);
        }

        $messages = $sync->listCached($user, $mailbox, $folder);

        if ($messages === []) {
            try {
                $page = $graph->actingAs($user)->listFolder($mailbox, $folder);
                $sync->rememberHeaders($user, $mailbox, $folder, $page['messages']);
                $messages = $page['messages'];
            } catch (MicrosoftGraphException $exception) {
                return response()->json(['error' => $exception->getMessage()], 422);
            }
        }

        return response()->json([
            'messages' => $states->applyToList($user, $mailbox, $folder, $messages),
            'cached' => true,
            'full' => $full,
        ]);
    }

    public function unread(Request $request, MicrosoftGraphMailService $graph, MailboxStateService $states): JsonResponse
    {
        $user = $this->effectiveUser($request->user());
        $mailbox = $this->mailbox($user?->microsoft_mailbox);

        if (! $user instanceof User || $mailbox === null) {
            return response()->json(['unread' => 0]);
        }

        return response()->json($this->unreadSnapshot($user, $mailbox, $graph, $states));
    }

    public function attachment(
        Request $request,
        MicrosoftGraphMailService $graph,
        string $message,
        string $attachment,
    ): \Illuminate\Http\Response {
        $user = $this->effectiveUser($request->user());
        $mailbox = $this->mailbox($user?->microsoft_mailbox);
        $messageId = EmailPlainText::decodeMessageId($message);
        $attachmentId = EmailPlainText::decodeMessageId($attachment);
        abort_unless($user instanceof User && $mailbox !== null, 403);
        $this->authorize('viewMailboxAttachment', $user);
        abort_if($messageId === null || $attachmentId === null, 404);

        try {
            $file = $graph->actingAs($user)->readAttachment($mailbox, $messageId, $attachmentId);
        } catch (MicrosoftGraphException) {
            abort(404);
        }

        $disposition = $request->boolean('download') || ! $file['inline'] ? 'attachment' : 'inline';

        try {
            app(UserActivityLogger::class)->logFileAccess(
                $user,
                $request,
                $disposition === 'attachment' ? 'download' : 'preview',
                metadata: [
                    'message_id' => Str::limit($messageId, 1000, ''),
                    'attachment_id' => Str::limit($attachmentId, 1000, ''),
                    'filename' => $file['name'],
                ],
            );
        } catch (\Throwable $exception) {
            report($exception);
        }

        return response($file['bytes'], 200, [
            'Content-Type' => $file['contentType'],
            'Content-Disposition' => $this->attachmentDisposition($disposition, $file['name']),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function attachmentDisposition(string $disposition, string $filename): string
    {
        $ascii = trim((string) preg_replace('/[^A-Za-z0-9._ -]/', '', Str::ascii($filename)), ". \t");

        if ($ascii === '') {
            $ascii = 'attachment';
        }

        if ($ascii === $filename) {
            return $disposition.'; filename="'.$ascii.'"';
        }

        return HeaderUtils::makeDisposition($disposition, $filename, $ascii);
    }

    public function updateState(
        Request $request,
        MicrosoftGraphMailService $graph,
        MailboxStateService $states,
    ): RedirectResponse {
        $user = $this->effectiveUser($request->user());
        $mailbox = $this->mailbox($user?->microsoft_mailbox);
        abort_unless($user instanceof User && $mailbox !== null, 403);

        $validated = $request->validate([
            'message' => ['required', 'string', 'max:700'],
            'is_read' => ['required', 'boolean'],
        ]);
        $messageId = EmailPlainText::decodeMessageId($validated['message']);
        abort_if($messageId === null, 404);

        $states->markRead(
            $user,
            $mailbox,
            $messageId,
            $request->boolean('is_read'),
            $graph->actingAs($user),
        );
        Cache::forget($this->unreadCacheKey($user, $mailbox));

        return back();
    }

    public function updateAllStates(
        Request $request,
        MicrosoftGraphMailService $graph,
        MailboxStateService $states,
    ): RedirectResponse {
        $user = $this->effectiveUser($request->user());
        $mailbox = $this->mailbox($user?->microsoft_mailbox);
        abort_unless($user instanceof User && $mailbox !== null, 403);

        $request->validate([
            'is_read' => ['required', 'boolean'],
        ]);
        $isRead = $request->boolean('is_read');

        try {
            $states->markAllRead($user, $mailbox, $isRead, $graph->actingAs($user));
        } catch (MicrosoftGraphException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        Cache::forget($this->unreadCacheKey($user, $mailbox));

        return back()->with(
            'success',
            $isRead
                ? 'Microsoft 365 is marking every inbox email as read.'
                : 'Microsoft 365 is marking every inbox email as unread.',
        );
    }

    public function archive(
        Request $request,
        MicrosoftGraphMailService $graph,
        MailboxStateService $states,
    ): RedirectResponse {
        $user = $this->effectiveUser($request->user());
        $mailbox = $this->mailbox($user?->microsoft_mailbox);
        abort_unless($user instanceof User && $mailbox !== null, 403);

        $validated = $request->validate([
            'message' => ['required', 'string', 'max:700'],
            'archived' => ['sometimes', 'boolean'],
        ]);
        $messageId = EmailPlainText::decodeMessageId($validated['message']);
        abort_if($messageId === null, 404);
        $archived = $request->boolean('archived', true);

        $states->archive(
            $user,
            $mailbox,
            $messageId,
            $graph->actingAs($user),
            null,
            $archived,
        );
        Cache::forget($this->unreadCacheKey($user, $mailbox));

        return redirect()
            ->route('mailbox.index', ['folder' => $archived ? 'inbox' : 'archive'])
            ->with('success', $archived ? 'The message was archived.' : 'The message was moved to the inbox.');
    }

    public function updateSignature(Request $request): RedirectResponse
    {
        $user = $this->effectiveUser($request->user());
        abort_unless($user instanceof User, 403);

        $validated = $request->validate([
            'signature' => ['nullable', 'string', 'max:2000'],
        ]);

        $signature = trim((string) ($validated['signature'] ?? ''));
        $user->mail_signature = $signature === '' ? null : $signature;
        $user->save();

        return back();
    }

    public function storeHeader(Request $request): RedirectResponse
    {
        $user = $this->effectiveUser($request->user());
        abort_unless($user instanceof User, 403);

        $validated = $request->validate([
            'header' => ['required', 'file', 'image', 'mimes:jpeg,jpg,png,gif,webp', 'max:1024'],
        ]);

        $file = $validated['header'];
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'png');
        $extension = in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true) ? $extension : 'png';
        $path = $file->storeAs('mail-headers', 'user-'.$user->id.'.'.$extension, 'public');

        if (is_string($user->mail_header_path) && $user->mail_header_path !== $path) {
            Storage::disk('public')->delete($user->mail_header_path);
        }

        $user->mail_header_path = $path;
        $user->save();

        return back();
    }

    public function destroyHeader(Request $request): RedirectResponse
    {
        $user = $this->effectiveUser($request->user());
        abort_unless($user instanceof User, 403);

        if (is_string($user->mail_header_path) && $user->mail_header_path !== '') {
            Storage::disk('public')->delete($user->mail_header_path);
        }

        $user->mail_header_path = null;
        $user->save();

        return back();
    }

    public function updateHeaderSize(Request $request): RedirectResponse
    {
        $user = $this->effectiveUser($request->user());
        abort_unless($user instanceof User, 403);

        $validated = $request->validate([
            'width' => ['required', 'integer', 'min:20', 'max:100'],
        ]);

        $user->mail_header_width = (int) $validated['width'];
        $user->save();

        return back();
    }

    public function updateFooter(Request $request): RedirectResponse
    {
        $user = $this->effectiveUser($request->user());
        abort_unless($user instanceof User, 403);

        $validated = $request->validate([
            'colors' => ['present', 'array', 'max:8'],
            'colors.*' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ]);

        $colors = array_values(array_map(
            fn (string $color): string => strtolower($color),
            $validated['colors'],
        ));
        $user->mail_footer_colors = $colors === [] ? null : $colors;
        $user->save();

        return back();
    }

    public function updateStationery(Request $request, MailStationery $stationery): RedirectResponse
    {
        $user = $this->effectiveUser($request->user());
        abort_unless($user instanceof User, 403);

        $validated = $request->validate([
            'header' => ['nullable', 'string', 'max:8000'],
            'footer' => ['nullable', 'string', 'max:8000'],
            'signatures' => ['present', 'array', 'max:12'],
            'signatures.*.id' => ['required', 'string', 'max:40'],
            'signatures.*.name' => ['required', 'string', 'max:80'],
            'signatures.*.html' => ['nullable', 'string', 'max:8000'],
            'new_signature_id' => ['nullable', 'string', 'max:40'],
            'reply_signature_id' => ['nullable', 'string', 'max:40'],
        ]);

        $stored = $stationery->store($validated);
        $user->mail_stationery = $stored;
        $default = collect($stored['signatures'])->firstWhere('id', $stored['new_signature_id']);
        $plain = trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", (string) ($default['html'] ?? ''))), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $user->mail_signature = $plain === '' ? null : mb_substr($plain, 0, 2000);
        $user->save();

        return back();
    }

    public function send(Request $request, MicrosoftGraphMailService $graph): RedirectResponse
    {
        $sender = $this->effectiveUser($request->user());
        abort_unless($sender instanceof User, 403);

        $validated = $request->validate([
            'to' => ['required', 'string', 'max:2000', $this->addressRule()],
            'cc' => ['nullable', 'string', 'max:2000', $this->addressRule()],
            'bcc' => ['nullable', 'string', 'max:2000', $this->addressRule()],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:20000'],
            'importance' => ['nullable', 'in:low,normal,high'],
            'save_recipients' => ['sometimes', 'boolean'],
            'draft_id' => ['nullable', 'string', 'max:500'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'max:2048'],
        ]);

        $leftover = app(EmailTemplateRenderer::class)
            ->leftoverPlaceholders($validated['subject'].' '.$validated['body']);

        if ($leftover !== []) {
            throw ValidationException::withMessages([
                'body' => 'Fill in or remove these placeholders before sending: {{'.implode('}}, {{', $leftover).'}}',
            ]);
        }

        $senderMailbox = strtolower(trim((string) $sender->microsoft_mailbox));
        $to = $this->withoutMailbox($this->addresses($validated['to'], 'to'), $senderMailbox);
        $cc = $this->withoutMailbox($this->addresses($validated['cc'] ?? '', 'cc'), $senderMailbox, $to);
        $bcc = $this->withoutMailbox($this->addresses($validated['bcc'] ?? '', 'bcc'), $senderMailbox, [...$to, ...$cc]);
        $body = $this->messageBody($validated['body']);
        $composed = app(MailboxComposition::class)->apply(
            $sender,
            $body['content'],
            $body['type'],
            $this->attachments($request),
        );

        if ($to === []) {
            throw ValidationException::withMessages([
                'to' => 'Add at least one recipient.',
            ]);
        }

        $draftId = $this->graphDraftId($validated['draft_id'] ?? null);

        try {
            if ($draftId !== null) {
                $graph->actingAs($sender)->saveDraft(
                    '',
                    $draftId,
                    $to,
                    $validated['subject'],
                    $composed['content'],
                    $composed['type'],
                    $cc,
                    $bcc,
                    $validated['importance'] ?? 'normal',
                    $composed['attachments'],
                );
                $graph->actingAs($sender)->sendSavedDraft('', $draftId);
            } else {
                $graph->actingAs($sender)->sendComposed(
                    '',
                    $to,
                    $validated['subject'],
                    $composed['content'],
                    $composed['type'],
                    $cc,
                    $bcc,
                    $validated['importance'] ?? 'normal',
                    $composed['attachments'],
                );
            }
        } catch (MicrosoftGraphException $exception) {
            throw ValidationException::withMessages([
                'body' => $exception->getMessage(),
            ]);
        }

        if ($request->boolean('save_recipients')) {
            try {
                $this->rememberRecipients($sender, array_merge($to, $cc, $bcc));
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        return redirect()
            ->route('mailbox.index', ['folder' => 'sent'])
            ->with('success', 'The message was saved and sent.');
    }

    public function storeDraft(Request $request, MicrosoftGraphMailService $graph): RedirectResponse
    {
        $sender = $this->effectiveUser($request->user());
        abort_unless($sender instanceof User, 403);

        $validated = $request->validate([
            'to' => ['nullable', 'string', 'max:2000', $this->addressRule()],
            'cc' => ['nullable', 'string', 'max:2000', $this->addressRule()],
            'bcc' => ['nullable', 'string', 'max:2000', $this->addressRule()],
            'subject' => ['nullable', 'string', 'max:255'],
            'body' => ['nullable', 'string', 'max:20000'],
            'importance' => ['nullable', 'in:low,normal,high'],
            'draft_id' => ['nullable', 'string', 'max:500'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'max:2048'],
        ]);

        $body = (string) ($validated['body'] ?? '');
        $subject = trim((string) ($validated['subject'] ?? ''));
        $hasMessage = trim($this->messageText($body)) !== '' || $subject !== '' || trim((string) ($validated['to'] ?? '')) !== '';
        $files = $request->file('attachments', []);
        $hasFiles = $files instanceof UploadedFile || (is_array($files) && $files !== []);

        if (! $hasMessage && ! $hasFiles) {
            throw ValidationException::withMessages([
                'body' => 'Write a subject, a recipient, or a message before saving the draft.',
            ]);
        }

        $senderMailbox = strtolower(trim((string) $sender->microsoft_mailbox));
        $to = $this->withoutMailbox($this->addresses($validated['to'] ?? '', 'to'), $senderMailbox);
        $cc = $this->withoutMailbox($this->addresses($validated['cc'] ?? '', 'cc'), $senderMailbox, $to);
        $bcc = $this->withoutMailbox($this->addresses($validated['bcc'] ?? '', 'bcc'), $senderMailbox, [...$to, ...$cc]);
        $content = preg_replace('#<script\b[^>]*>.*?</script>#is', '', $body) ?? $body;
        $type = $content !== strip_tags($content) ? 'HTML' : 'Text';

        try {
            $graph->actingAs($sender)->saveDraft(
                '',
                $this->graphDraftId($validated['draft_id'] ?? null),
                $to,
                $subject,
                $content,
                $type,
                $cc,
                $bcc,
                $validated['importance'] ?? 'normal',
                $this->attachments($request),
            );
        } catch (MicrosoftGraphException $exception) {
            throw ValidationException::withMessages([
                'body' => $exception->getMessage(),
            ]);
        }

        return redirect()
            ->route('mailbox.index', ['folder' => 'drafts'])
            ->with('success', 'The message was saved as a draft.');
    }

    public function storeTemplate(Request $request, EmailTemplateRenderer $renderer): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:255'],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:50000'],
        ]);

        $body = $renderer->sanitize($validated['body']);
        $text = trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />'], ' ', $body))));

        if ($text === '') {
            throw ValidationException::withMessages([
                'body' => 'Write a message before saving a template.',
            ]);
        }

        EmailTemplate::query()->create([
            'name' => trim($validated['name']),
            'category' => trim((string) ($validated['category'] ?? '')) !== '' ? trim((string) $validated['category']) : 'mailbox',
            'subject' => trim($validated['subject']),
            'body' => $body,
            'is_active' => true,
            'owner_id' => $request->user()->id,
            'visibility' => 'private',
            'is_system' => false,
        ]);

        return back()->with('success', 'Template saved.');
    }

    public function storeRecipient(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'name' => ['nullable', 'string', 'max:120'],
        ]);

        $email = strtolower(trim($validated['email']));
        $name = trim((string) ($validated['name'] ?? ''));

        MailSavedRecipient::query()->updateOrCreate(
            [
                'user_id' => $request->user()->id,
                'email' => $email,
            ],
            [
                'name' => $name !== '' ? $name : null,
            ],
        );

        return back();
    }

    public function destroyRecipient(Request $request, MailSavedRecipient $recipient): RedirectResponse
    {
        abort_unless($recipient->user_id === $request->user()->id, 403);

        $recipient->delete();

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function openMessage(
        User $user,
        string $mailbox,
        string $folder,
        string $encodedId,
        string $messageId,
        MicrosoftGraphMailService $graph,
        MailboxSyncService $sync,
        bool $embedAttachments,
        bool $loadImages = false,
    ): array {
        $cached = $sync->cachedBody($user, $mailbox, $encodedId, $loadImages);

        if (is_array($cached)) {
            if ($embedAttachments && ($cached['images'] ?? []) === [] && ($cached['has_attachments'] ?? false)) {
                $presented = $graph->actingAs($user)->listAttachmentMetadata($mailbox, $messageId);
                $cached['attachments'] = $presented['attachments'] !== []
                    ? $presented['attachments']
                    : ($cached['attachments'] ?? []);
            }

            return $this->presentBody($cached, $loadImages);
        }

        $message = $graph->actingAs($user)->readMessage(
            $mailbox,
            $messageId,
            $folder === 'drafts',
            $embedAttachments,
        );
        $sync->storeBody($user, $mailbox, $folder, $message);

        return $this->presentBody($message, $loadImages);
    }

    /**
     * @param  array<string, mixed>  $message
     * @return array<string, mixed>
     */
    private function presentBody(array $message, bool $loadImages): array
    {
        $html = MailHtmlSanitizer::sanitize((string) ($message['html'] ?? ''), $loadImages);
        $message['html'] = $html;
        $message['blocked_images'] = MailHtmlSanitizer::hasBlockedImages($html);

        if (! $loadImages) {
            $message['images'] = array_values(array_filter(
                is_array($message['images'] ?? null) ? $message['images'] : [],
                fn (mixed $image): bool => is_array($image) && str_starts_with((string) ($image['src'] ?? ''), 'data:image/'),
            ));
        }

        return $message;
    }

    private function effectiveUser(mixed $user): ?User
    {
        if (! $user instanceof User) {
            return null;
        }

        return $user->fresh() ?? $user;
    }

    private function unreadCacheKey(User $user, string $mailbox): string
    {
        return 'mailbox-unread:'.$user->id.':'.$mailbox;
    }

    private function unreadStaleCacheKey(User $user, string $mailbox): string
    {
        return $this->unreadCacheKey($user, $mailbox).':stale';
    }

    private function graphDraftId(mixed $token): ?string
    {
        if (! is_string($token) || trim($token) === '') {
            return null;
        }

        $id = EmailPlainText::decodeMessageId($token);

        if ($id === null) {
            throw ValidationException::withMessages([
                'body' => 'That draft could not be opened.',
            ]);
        }

        return $id;
    }

    private function mailbox(mixed $mailbox): ?string
    {
        if (! is_string($mailbox)) {
            return null;
        }

        $mailbox = strtolower(trim($mailbox));

        return $mailbox === '' ? null : $mailbox;
    }

    private function folder(mixed $folder): string
    {
        return in_array($folder, ['sent', 'archive', 'drafts'], true) ? $folder : 'inbox';
    }

    private function status(string $folder, mixed $status): string
    {
        if ($folder !== 'inbox') {
            return 'all';
        }

        return in_array($status, ['read', 'unread'], true) ? $status : 'all';
    }

    private function searchQuery(mixed $query): string
    {
        $query = trim(preg_replace('/\s+/u', ' ', (string) $query) ?? '');
        $query = str_replace(['"', '\\'], '', $query);

        return mb_substr(trim($query), 0, 80);
    }

    /**
     * @return array<string, string>
     */
    private function leadContext(User $user): array
    {
        $uuid = request()->query('lead');

        if (! is_string($uuid) || $uuid === '' || (! Gate::forUser($user)->allows('view-leads') && ! Gate::forUser($user)->allows('view-projects'))) {
            return [];
        }

        $lead = Lead::query()->where('uuid', $uuid)->first();

        if ($lead === null) {
            return [];
        }

        $lead->loadMissing([
            'contractor:id,name',
            'contractorContact:id,name,email',
            'project:id,name,project_number,site_address_line_1,site_address_line_2,site_city,site_state,site_postal_code',
            'requestItems:id,lead_id,term,status',
            'introductionSender:id,name',
        ]);
        $project = $lead->project;

        if ($project instanceof Project && ! ProjectAccess::canOpen($user, $project)) {
            return [];
        }
        $contact = (string) ($lead->contractorContact?->name ?? '');
        $contactEmail = $this->emailAddress($lead->contractorContact?->email);

        if ($contactEmail === '') {
            $contactEmail = $this->emailAddress($lead->email_from);
        }
        $job = (string) ($lead->job_name ?? '');
        $city = (string) ($lead->city ?? '');
        $address = collect([
            $project?->site_address_line_1,
            $project?->site_address_line_2,
            $project?->site_city,
            $project?->site_state,
            $project?->site_postal_code,
        ])->map(fn (mixed $part): string => trim((string) $part))->filter()->implode(', ');

        return [
            'lead_contact_name' => $contact,
            'lead_company' => (string) ($lead->contractor?->name ?? ''),
            'lead_job_name' => $job,
            'lead_city' => $city,
            'lead_email' => $contactEmail,
            'contact_first_name' => trim(explode(' ', $contact)[0] ?? ''),
            'contact_email' => $contactEmail,
            'referrer_name' => trim((string) ($lead->referred_by ?? '')),
            'approved_request_lines' => $lead->requestItems
                ->where('status', LeadRequestItem::APPROVED)
                ->pluck('term')
                ->implode("\n"),
            'introduction_sent_at' => $lead->introduction_sent_at?->toIso8601String() ?? '',
            'introduction_sent_by' => (string) ($lead->introductionSender?->name ?? ''),
            'recipient_name' => $contact,
            'job_name' => $job,
            'project_name' => (string) ($project?->name ?? $job),
            'project_number' => (string) ($project?->project_number ?? ''),
            'project_address' => $address !== '' ? $address : $city,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function projectContext(User $user): array
    {
        $uuid = request()->query('project');

        if (! is_string($uuid) || $uuid === '' || ! ProjectAccess::canView($user)) {
            return [];
        }

        $project = Project::query()->where('uuid', $uuid)->first();

        if (! $project instanceof Project || ! ProjectAccess::canOpen($user, $project)) {
            return [];
        }

        return app(ProjectEmailContext::class)->values($user, $project);
    }

    private function emailAddress(mixed $value): string
    {
        $text = trim((string) $value);

        if (preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $text, $match) !== 1) {
            return '';
        }

        $email = strtolower($match[0]);

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
    }

    /**
     * @param  list<array<string, mixed>>  $messages
     * @param  array<string, mixed>|null  $message
     * @param  list<array{id: int, name: string|null, email: string}>  $savedRecipients
     * @return array<string, mixed>
     */
    private function props(
        ?string $mailbox,
        string $folder,
        array $messages,
        ?string $nextCursor,
        ?array $message,
        ?string $error,
        array $savedRecipients = [],
        ?User $user = null,
        int $unreadCount = 0,
        int $blockedCount = 0,
        string $status = 'all',
        string $query = '',
    ): array {
        return [
            'mailbox' => $mailbox,
            'folder' => $folder,
            'status' => $status,
            'query' => $query,
            'messages' => $messages,
            'nextCursor' => $nextCursor,
            'message' => $message,
            'graphError' => $error,
            'savedRecipients' => $savedRecipients,
            'signature' => $user?->mail_signature,
            'headerUrl' => $user?->mailHeaderUrl(),
            'headerWidth' => $user?->mailHeaderWidth() ?? 100,
            'footerColors' => $user?->mailFooterColors() ?? [],
            'stationery' => app(MailStationery::class)->payload($user),
            'emailTemplates' => $user
                ? app(EmailTemplateRenderer::class)->availableFor(
                    $user,
                    array_merge($this->projectContext($user), $this->leadContext($user)),
                    is_string(request()->query('template')) ? request()->query('template') : null,
                )
                : [],
            'composeTemplateValues' => $user
                ? array_map(
                    fn (mixed $value): string => trim((string) $value),
                    [
                        ...app(EmailTemplateRenderer::class)->senderValues($user),
                        ...$this->projectContext($user),
                        ...$this->leadContext($user),
                    ],
                )
                : [],
            'unreadCount' => $unreadCount,
            'blockedCount' => $blockedCount,
            'deliveryProblems' => app(MailAuthentication::class)->problemsForMailbox($mailbox),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $messages
     */
    private function unreadFloor(string $folder, array $messages, int $counted): int
    {
        if ($folder !== 'inbox') {
            return $counted;
        }

        $visible = 0;

        foreach ($messages as $message) {
            if (is_array($message) && ($message['is_read'] ?? true) === false) {
                $visible++;
            }
        }

        return max($counted, $visible);
    }

    /**
     * @return array{unread: int, blocked: int, messages: list<array{id: string, subject: string, from: string, preview: string}>, error?: bool}
     */
    private function unreadSnapshot(
        User $user,
        string $mailbox,
        MicrosoftGraphMailService $graph,
        MailboxStateService $states,
    ): array {
        $cacheKey = $this->unreadCacheKey($user, $mailbox);
        $cached = Cache::get($cacheKey);

        if (
            is_array($cached)
            && is_int($cached['unread'] ?? null)
            && is_array($cached['messages'] ?? null)
            && is_int($cached['blocked'] ?? null)
        ) {
            $snapshot = [
                'unread' => $cached['unread'],
                'messages' => $cached['messages'],
                'blocked' => $cached['blocked'],
            ];

            return ($cached['error'] ?? false) === true
                ? $snapshot + ['error' => true]
                : $snapshot;
        }

        $stale = Cache::get($this->unreadStaleCacheKey($user, $mailbox));
        $graphUnread = 0;
        $messages = [];
        $bounces = ['unread' => 0, 'total' => 0];
        $failed = false;
        $monitor = $graph->actingAs($user)->withTimeouts(
            (int) config('services.microsoft.monitor_request_timeout', 3),
            (int) config('services.microsoft.monitor_connect_timeout', 1),
        );

        try {
            $graphUnread = $monitor->unreadInboxCount($mailbox);
            $bounces = $monitor->bounceStats($mailbox, $graphUnread);
        } catch (MicrosoftGraphException $exception) {
            $failed = true;
            report($exception);
        }

        try {
            $messages = $states->dropCleared(
                $user,
                $mailbox,
                $monitor->recentUnread($mailbox),
            );
        } catch (MicrosoftGraphException $exception) {
            $failed = true;
            $messages = [];
            report($exception);
        }

        if (
            $failed
            && is_array($stale)
            && is_int($stale['unread'] ?? null)
            && is_array($stale['messages'] ?? null)
            && is_int($stale['blocked'] ?? null)
        ) {
            $snapshot = [
                'unread' => $stale['unread'],
                'messages' => $stale['messages'],
                'blocked' => $stale['blocked'],
                'error' => true,
            ];
            Cache::put($cacheKey, $snapshot, 30);

            return $snapshot;
        }

        $snapshot = [
            'unread' => max(
                $states->unreadCount($user, $mailbox, max(0, $graphUnread - $bounces['unread'])),
                count($messages),
            ),
            'messages' => $messages,
            'blocked' => $bounces['total'],
        ];

        Cache::put($cacheKey, $failed ? $snapshot + ['error' => true] : $snapshot, $failed ? 30 : 8);

        if (! $failed) {
            Cache::put($this->unreadStaleCacheKey($user, $mailbox), $snapshot, 86400);
        }

        return $failed ? $snapshot + ['error' => true] : $snapshot;
    }

    private function unreadTotal(
        User $user,
        string $mailbox,
        MicrosoftGraphMailService $graph,
        MailboxStateService $states,
    ): int {
        return $this->unreadSnapshot($user, $mailbox, $graph, $states)['unread'];
    }

    /**
     * @return list<array{id: int, name: string|null, email: string}>
     */
    private function savedRecipients(?User $user): array
    {
        if ($user === null) {
            return [];
        }

        return $user->savedMailRecipients()
            ->get(['id', 'name', 'email'])
            ->map(fn (MailSavedRecipient $recipient): array => [
                'id' => $recipient->id,
                'name' => $recipient->name,
                'email' => $recipient->email,
            ])
            ->all();
    }

    private function addressRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if (! is_string($value)) {
                return;
            }

            foreach ($this->addressParts($value) as $part) {
                $email = $this->mailboxAddress($part);

                if ($email === '') {
                    continue;
                }

                if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                    $fail('Enter a valid email address.');
                }
            }
        };
    }

    /**
     * @return list<string>
     */
    private function addresses(string $value, string $field): array
    {
        $emails = [];

        foreach ($this->addressParts($value) as $part) {
            $email = $this->mailboxAddress($part);

            if ($email === '') {
                continue;
            }

            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                throw ValidationException::withMessages([
                    $field => 'Enter a valid email address.',
                ]);
            }

            $emails[$email] = $email;
        }

        return array_values($emails);
    }

    /**
     * @return list<string>
     */
    private function addressParts(string $value): array
    {
        $parts = [];
        $current = '';
        $depth = 0;
        $length = strlen($value);

        for ($index = 0; $index < $length; $index++) {
            $char = $value[$index];

            if ($char === '<') {
                $depth++;
            } elseif ($char === '>') {
                $depth = max(0, $depth - 1);
            }

            if (($char === ',' || $char === ';') && $depth === 0 && str_contains($current, '@')) {
                $parts[] = $current;
                $current = '';

                continue;
            }

            $current .= $char;
        }

        if (trim($current) !== '') {
            $parts[] = $current;
        }

        return $parts;
    }

    /**
     * @param  list<string>  $emails
     * @param  list<string>  $skip
     * @return list<string>
     */
    private function withoutMailbox(array $emails, string $mailbox, array $skip = []): array
    {
        $skip = array_map(static fn (string $email): string => strtolower($email), $skip);
        $kept = [];

        foreach ($emails as $email) {
            $email = strtolower($email);

            if ($email === '' || $email === $mailbox || in_array($email, $skip, true) || in_array($email, $kept, true)) {
                continue;
            }

            $kept[] = $email;
        }

        return $kept;
    }

    private function mailboxAddress(string $part): string
    {
        $part = trim($part);

        if (preg_match('/<([^<>]+)>/', $part, $matches) === 1) {
            $part = trim($matches[1]);
        }

        return strtolower($part);
    }

    /**
     * @return array{type: string, content: string}
     */
    private function messageBody(string $body): array
    {
        if (mb_strlen($this->messageText($body)) < 8) {
            throw ValidationException::withMessages([
                'body' => 'Write at least 8 characters before sending.',
            ]);
        }

        $content = preg_replace('#<script\b[^>]*>.*?</script>#is', '', $body) ?? $body;
        $type = $content !== strip_tags($content) ? 'HTML' : 'Text';

        return [
            'type' => $type,
            'content' => $content,
        ];
    }

    private function messageText(string $body): string
    {
        $own = preg_split('/<hr\b/i', $body, 2)[0] ?? $body;
        $own = preg_replace('/<div\b[^>]*\bdata-mail-section="(?:header|signature|footer)"[^>]*>.*?<\/div>/is', ' ', $own) ?? $own;
        $own = str_ireplace(['<br>', '<br/>', '<br />'], ' ', $own);
        $own = html_entity_decode(strip_tags($own), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $own = preg_replace('/\s+/u', ' ', $own) ?? $own;

        return trim($own);
    }

    /**
     * @return list<array{name: string, contentType: string, bytes: string}>
     */
    private function attachments(Request $request): array
    {
        $files = $request->file('attachments', []);

        if ($files instanceof UploadedFile) {
            $files = [$files];
        }

        if (! is_array($files)) {
            return [];
        }

        $attachments = [];
        $bytes = 0;

        foreach ($files as $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }

            $contents = $file->getContent();
            $bytes += strlen($contents);

            if ($bytes > 3_500_000) {
                throw ValidationException::withMessages([
                    'attachments' => 'Attachments must stay under 3.5 MB together.',
                ]);
            }

            $attachments[] = [
                'name' => $file->getClientOriginalName(),
                'contentType' => $file->getMimeType() ?: 'application/octet-stream',
                'bytes' => $contents,
            ];
        }

        return $attachments;
    }

    /**
     * @param  list<string>  $emails
     */
    private function rememberRecipients(User $user, array $emails): void
    {
        foreach ($emails as $email) {
            MailSavedRecipient::query()->firstOrCreate([
                'user_id' => $user->id,
                'email' => $email,
            ]);
        }
    }
}
