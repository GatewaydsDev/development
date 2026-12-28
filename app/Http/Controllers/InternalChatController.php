<?php

namespace App\Http\Controllers;

use App\Models\InternalChatGroup;
use App\Models\InternalMessage;
use App\Models\InternalMessageAttachment;
use App\Models\InternalMessageReaction;
use App\Models\InternalMessageRead;
use App\Models\User;
use App\Policies\InternalMessageAttachmentPolicy;
use App\Services\UserActivityLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class InternalChatController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $this->superAdmin($request);
        $after = max(0, (int) $request->query('after', 0));
        $with = (int) $request->query('with', 0);
        $groupId = (int) $request->query('group', 0);
        $messages = collect();

        $readThrough = 0;
        $typing = [];

        if ($groupId > 0) {
            $room = $this->group($user, $groupId);
            $query = $room->messages()->with(['user:id,name,avatar', 'attachments', 'replyTo.user:id,name', 'reactions']);
            $messages = $after > 0
                ? $query->where('id', '>', $after)->orderBy('id')->limit(50)->get()
                : $query->orderByDesc('id')->limit(40)->get()->reverse()->values();
            $readThrough = $this->groupReadThrough($user, $room);
            $typing = $this->typingNames($this->typingKey('group', $room->id), $user);
        } elseif ($with > 0) {
            $peer = $this->peer($user, $with);
            $query = $this->conversation($user, $peer)->with(['user:id,name,avatar', 'attachments', 'replyTo.user:id,name', 'reactions']);
            $messages = $after > 0
                ? $query->where('id', '>', $after)->orderBy('id')->limit(50)->get()
                : $query->orderByDesc('id')->limit(40)->get()->reverse()->values();
            $readThrough = $this->readCursor($peer, $user->id);
            $typing = $this->typingNames($this->typingKey('dm', min($user->id, $peer->id).':'.max($user->id, $peer->id)), $user);
        }

        return response()->json([
            'messages' => $messages->map(fn (InternalMessage $message): array => $this->payload($message, $user, $readThrough))->values(),
            'unread' => $this->unreadCount($user),
            'participants' => $this->participants($user),
            'groups' => $this->groups($user),
            'read_through' => $readThrough,
            'typing' => $typing,
        ]);
    }

    public function unread(Request $request): JsonResponse
    {
        $user = $this->superAdmin($request);
        $latest = InternalMessage::query()
            ->with('user:id,name')
            ->where('recipient_id', $user->id)
            ->orderByDesc('id')
            ->get()
            ->first(fn (InternalMessage $message): bool => $message->id > $this->readCursor($user, (int) $message->user_id));

        $groupLatest = $this->unreadGroupMessages($user)->sortByDesc('id')->first();

        if ($groupLatest instanceof InternalMessage && (! $latest instanceof InternalMessage || $groupLatest->id > $latest->id)) {
            $latest = $groupLatest;
        }

        return response()->json([
            'unread' => $this->unreadCount($user),
            'latest' => $latest instanceof InternalMessage ? [
                'id' => $latest->id,
                'user_id' => $latest->user_id,
                'name' => ($latest->user?->name ?: 'Super administrator').($latest->group_id ? ' in '.($latest->group?->name ?? 'group chat') : ''),
                'preview' => $this->preview($latest),
            ] : null,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $this->superAdmin($request);
        $validated = $request->validate([
            'recipient_id' => ['required_without:group_id', 'nullable', 'integer'],
            'group_id' => ['required_without:recipient_id', 'nullable', 'integer'],
            'body' => ['nullable', 'string', 'max:4000'],
            'reply_to_message_id' => ['nullable', 'integer'],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*' => ['file', 'max:10240', 'mimes:jpg,jpeg,png,gif,webp,pdf,txt,csv,doc,docx,xls,xlsx', 'mimetypes:image/jpeg,image/png,image/gif,image/webp,application/pdf,text/plain,text/csv,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        ]);
        $group = ! empty($validated['group_id']) ? $this->group($user, (int) $validated['group_id']) : null;
        $recipient = $group ? null : $this->peer($user, (int) $validated['recipient_id']);

        $body = trim((string) ($validated['body'] ?? ''));
        $files = $request->file('files', []);

        if ($body === '' && $files === []) {
            return response()->json([
                'message' => 'Write a message or attach a file.',
                'errors' => ['body' => ['Write a message or attach a file.']],
            ], 422);
        }

        $replyId = isset($validated['reply_to_message_id']) ? (int) $validated['reply_to_message_id'] : null;

        if ($replyId) {
            $this->visibleMessage($user, $replyId, $recipient, $group);
        }

        $message = DB::transaction(function () use ($user, $recipient, $group, $body, $files, $replyId): InternalMessage {
            $message = InternalMessage::query()->create([
                'user_id' => $user->id,
                'recipient_id' => $recipient?->id,
                'group_id' => $group?->id,
                'body' => $body !== '' ? $body : null,
                'reply_to_message_id' => $replyId ?: null,
            ]);

            foreach ($files as $file) {
                $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension());
                $stored = $file->storeAs(
                    'internal-chat/'.$message->id,
                    Str::uuid()->toString().'.'.$extension,
                    'local',
                );

                $message->attachments()->create([
                    'path' => $stored,
                    'original_name' => $this->safeName($file->getClientOriginalName(), $extension),
                    'mime' => $this->mimeFor($extension, (string) $file->getMimeType()),
                    'size' => $file->getSize() ?: 0,
                    'is_image' => in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true),
                ]);
            }

            return $message;
        });

        $message->load(['user:id,name,avatar', 'attachments', 'replyTo.user:id,name', 'reactions']);

        if ($group) {
            $this->advanceGroupCursor($user, $group, $message->id);
        } else {
            $this->advanceReadCursor($user, $recipient->id, $message->id);
        }

        return response()->json([
            'message' => $this->payload($message, $user),
        ]);
    }

    public function storeGroup(Request $request): JsonResponse
    {
        $user = $this->superAdmin($request);
        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:120'],
            'member_ids' => ['required', 'array', 'min:2', 'max:30'],
            'member_ids.*' => ['integer', 'distinct'],
        ]);
        $members = collect($validated['member_ids'])->map(fn (int $id): User => $this->peer($user, $id));

        $group = DB::transaction(function () use ($user, $validated, $members): InternalChatGroup {
            $group = InternalChatGroup::query()->create([
                'name' => trim((string) ($validated['name'] ?? '')) ?: $members->pluck('name')->prepend($user->name)->take(3)->implode(', '),
                'created_by' => $user->id,
            ]);
            $group->members()->attach($members->pluck('id')->prepend($user->id)->all());

            return $group;
        });

        return response()->json(['group' => $this->groupPayload($group, $user)], 201);
    }

    public function addGroupMembers(Request $request, InternalChatGroup $group): JsonResponse
    {
        $user = $this->superAdmin($request);
        $this->group($user, $group->id);
        $validated = $request->validate([
            'member_ids' => ['required', 'array', 'min:1', 'max:30'],
            'member_ids.*' => ['integer', 'distinct'],
        ]);

        foreach ($validated['member_ids'] as $id) {
            $this->peer($user, (int) $id);
        }

        $group->members()->syncWithoutDetaching($validated['member_ids']);

        return response()->json(['group' => $this->groupPayload($group->fresh(), $user)]);
    }

    public function leaveGroup(Request $request, InternalChatGroup $group): JsonResponse
    {
        $user = $this->superAdmin($request);
        $this->group($user, $group->id);
        $group->members()->detach($user->id);

        return response()->json(['unread' => $this->unreadCount($user)]);
    }

    public function typing(Request $request): JsonResponse
    {
        $user = $this->superAdmin($request);
        $validated = $request->validate([
            'with_user_id' => ['required_without:group_id', 'nullable', 'integer'],
            'group_id' => ['required_without:with_user_id', 'nullable', 'integer'],
        ]);

        if (! empty($validated['group_id'])) {
            $room = $this->group($user, (int) $validated['group_id']);
            $key = $this->typingKey('group', $room->id);
        } else {
            $peer = $this->peer($user, (int) $validated['with_user_id']);
            $key = $this->typingKey('dm', min($user->id, $peer->id).':'.max($user->id, $peer->id));
        }

        $current = Cache::get($key, []);
        $current[$user->id] = ['name' => $user->name, 'until' => now()->addSeconds(6)->getTimestamp()];
        Cache::put($key, $current, now()->addSeconds(8));

        return response()->json(['ok' => true]);
    }

    public function react(Request $request, InternalMessage $message): JsonResponse
    {
        $user = $this->superAdmin($request);
        $this->canSee($user, $message);
        $emoji = (string) $request->validate([
            'emoji' => ['required', 'string', 'in:'.implode(',', InternalMessageReaction::ALLOWED)],
        ])['emoji'];
        $existing = InternalMessageReaction::query()
            ->where('internal_message_id', $message->id)
            ->where('user_id', $user->id)
            ->where('emoji', $emoji)
            ->first();

        if ($existing instanceof InternalMessageReaction) {
            $existing->delete();
        } else {
            $message->reactions()->create(['user_id' => $user->id, 'emoji' => $emoji]);
        }

        $message->load('reactions');

        return response()->json(['reactions' => $this->reactionPayload($message, $user)]);
    }

    public function markRead(Request $request): JsonResponse
    {
        $user = $this->superAdmin($request);
        $validated = $request->validate([
            'with_user_id' => ['required_without:group_id', 'nullable', 'integer'],
            'group_id' => ['required_without:with_user_id', 'nullable', 'integer'],
            'message_id' => ['required', 'integer', 'min:0'],
        ]);

        if (! empty($validated['group_id'])) {
            $this->advanceGroupCursor($user, $this->group($user, (int) $validated['group_id']), (int) $validated['message_id']);

            return response()->json(['unread' => $this->unreadCount($user)]);
        }

        $peer = $this->peer($user, (int) $validated['with_user_id']);

        $this->advanceReadCursor($user, $peer->id, (int) $validated['message_id']);

        return response()->json(['unread' => $this->unreadCount($user)]);
    }

    public function file(Request $request, InternalMessageAttachment $attachment): BinaryFileResponse
    {
        $user = $this->superAdmin($request);
        abort_unless(app(InternalMessageAttachmentPolicy::class)->view($user, $attachment), 403);
        abort_unless($this->safePath($attachment->path) && Storage::disk('local')->exists($attachment->path), 404);

        $download = $request->boolean('download') || ! $attachment->is_image;
        app(UserActivityLogger::class)->logFileAccess(
            $request->user(),
            $request,
            $download ? 'download' : 'preview',
            $attachment,
        );
        $name = $this->safeName($attachment->original_name, pathinfo($attachment->original_name, PATHINFO_EXTENSION));

        return response()->file(Storage::disk('local')->path($attachment->path), [
            'Content-Type' => $attachment->is_image ? $attachment->mime : 'application/octet-stream',
            'Content-Disposition' => ($download ? 'attachment' : 'inline').'; filename="'.$name.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function superAdmin(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->hasPermission('use-internal-chat'), 403);

        return $user;
    }

    private function advanceReadCursor(User $user, int $peerId, int $messageId): void
    {
        $latest = (int) $this->conversation($user, User::query()->findOrFail($peerId))->max('id');
        $next = min(max($this->readCursor($user, $peerId), $messageId), $latest);

        InternalMessageRead::query()->updateOrCreate(
            ['user_id' => $user->id, 'with_user_id' => $peerId],
            ['last_read_message_id' => $next],
        );
    }

    private function readCursor(User $user, int $peerId): int
    {
        return (int) InternalMessageRead::query()
            ->where('user_id', $user->id)
            ->where('with_user_id', $peerId)
            ->value('last_read_message_id');
    }

    private function unreadCount(User $user, ?int $peerId = null): int
    {
        $query = InternalMessage::query()->where('recipient_id', $user->id);

        if ($peerId !== null) {
            return $query->where('user_id', $peerId)->where('id', '>', $this->readCursor($user, $peerId))->count();
        }

        return $query->get()
            ->filter(fn (InternalMessage $message): bool => $message->id > $this->readCursor($user, (int) $message->user_id))
            ->count() + $this->unreadGroupMessages($user)->count();
    }

    private function isMember(User $user, int $groupId): bool
    {
        return DB::table('internal_chat_group_members')
            ->where('internal_chat_group_id', $groupId)
            ->where('user_id', $user->id)
            ->exists();
    }

    private function group(User $user, int $id): InternalChatGroup
    {
        abort_unless($this->isMember($user, $id), 404);

        return InternalChatGroup::query()->findOrFail($id);
    }

    private function advanceGroupCursor(User $user, InternalChatGroup $group, int $messageId): void
    {
        $latest = (int) $group->messages()->max('id');
        $current = (int) DB::table('internal_chat_group_members')
            ->where('internal_chat_group_id', $group->id)->where('user_id', $user->id)->value('last_read_message_id');

        DB::table('internal_chat_group_members')
            ->where('internal_chat_group_id', $group->id)->where('user_id', $user->id)
            ->update(['last_read_message_id' => min(max($current, $messageId), $latest)]);
    }

    /**
     * @return Collection<int, InternalMessage>
     */
    private function unreadGroupMessages(User $user, ?int $groupId = null): Collection
    {
        $cursors = DB::table('internal_chat_group_members')
            ->where('user_id', $user->id)
            ->when($groupId, fn ($query) => $query->where('internal_chat_group_id', $groupId))
            ->pluck('last_read_message_id', 'internal_chat_group_id');

        if ($cursors->isEmpty()) {
            return collect();
        }

        return InternalMessage::query()
            ->with(['user:id,name', 'group:id,name'])
            ->whereIn('group_id', $cursors->keys())
            ->where('user_id', '!=', $user->id)
            ->get()
            ->filter(fn (InternalMessage $message): bool => $message->id > (int) $cursors[$message->group_id])
            ->values();
    }

    /**
     * @return list<array{id: int, name: string, members: list<array{id: int, name: string}>, unread: int}>
     */
    private function groups(User $user): array
    {
        return InternalChatGroup::query()
            ->whereHas('members', fn ($query) => $query->whereKey($user->id))
            ->with('members:id,name')
            ->orderBy('name')
            ->get()
            ->map(fn (InternalChatGroup $group): array => $this->groupPayload($group, $user))
            ->all();
    }

    /**
     * @return array{id: int, name: string, members: list<array{id: int, name: string}>, unread: int}
     */
    private function groupPayload(InternalChatGroup $group, User $user): array
    {
        $group->loadMissing('members:id,name');

        return [
            'id' => $group->id,
            'name' => $group->name,
            'members' => $group->members->map(fn (User $member): array => ['id' => $member->id, 'name' => $member->name])->values()->all(),
            'unread' => $this->unreadGroupMessages($user, $group->id)->count(),
        ];
    }

    private function peer(User $user, int $id): User
    {
        $peer = User::query()->find($id);
        abort_unless($peer instanceof User && $peer->id !== $user->id && $peer->hasPermission('use-internal-chat'), 422);

        return $peer;
    }

    private function conversation(User $user, User $peer): Builder
    {
        return InternalMessage::query()->where(function ($query) use ($user, $peer): void {
            $query->where(fn ($side) => $side->where('user_id', $user->id)->where('recipient_id', $peer->id))
                ->orWhere(fn ($side) => $side->where('user_id', $peer->id)->where('recipient_id', $user->id));
        });
    }

    /**
     * @return list<array{id: int, name: string, unread: int}>
     */
    private function participants(User $user): array
    {
        return User::query()
            ->with('level')
            ->whereKeyNot($user->id)
            ->visibleTo($user)
            ->orderBy('name')
            ->get()
            ->filter(fn (User $person): bool => $person->hasPermission('use-internal-chat'))
            ->map(fn (User $person): array => [
                'id' => $person->id,
                'name' => $person->name,
                'unread' => $this->unreadCount($user, $person->id),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * @return array<string, mixed>
     */
    private function payload(InternalMessage $message, User $viewer, int $readThrough = 0): array
    {
        $reply = $message->relationLoaded('replyTo') ? $message->replyTo : null;

        return [
            'id' => $message->id,
            'body' => $message->body,
            'created_at' => $message->created_at?->toIso8601String(),
            'mine' => $message->user_id === $viewer->id,
            'status' => $message->user_id === $viewer->id ? ($readThrough >= $message->id ? 'read' : 'sent') : null,
            'user' => [
                'id' => $message->user?->id,
                'name' => $message->user?->name ?: 'Super administrator',
                'initials' => $message->user?->initials,
                'avatar_url' => $message->user?->avatar_url,
            ],
            'reply' => $reply instanceof InternalMessage ? [
                'id' => $reply->id,
                'name' => $reply->user?->name ?: 'Teammate',
                'body' => $this->preview($reply),
            ] : null,
            'reactions' => $this->reactionPayload($message, $viewer),
            'attachments' => $message->attachments->map(fn (InternalMessageAttachment $file): array => [
                'id' => $file->id,
                'name' => $file->original_name,
                'mime' => $file->mime,
                'size' => $file->size,
                'image' => $file->is_image,
                'url' => route('internal-chat.file', $file),
            ])->values()->all(),
        ];
    }

    /**
     * @return list<array{emoji: string, count: int, mine: bool}>
     */
    private function reactionPayload(InternalMessage $message, User $viewer): array
    {
        $groups = [];

        foreach ($message->reactions as $reaction) {
            $groups[$reaction->emoji] ??= ['emoji' => $reaction->emoji, 'count' => 0, 'mine' => false];
            $groups[$reaction->emoji]['count']++;
            $groups[$reaction->emoji]['mine'] = $groups[$reaction->emoji]['mine'] || (int) $reaction->user_id === (int) $viewer->id;
        }

        return array_values($groups);
    }

    private function canSee(User $user, InternalMessage $message): void
    {
        if ($message->group_id) {
            abort_unless($this->isMember($user, (int) $message->group_id), 404);

            return;
        }

        abort_unless(in_array((int) $user->id, [(int) $message->user_id, (int) $message->recipient_id], true), 404);
    }

    private function visibleMessage(User $user, int $messageId, ?User $recipient, ?InternalChatGroup $group): void
    {
        $message = InternalMessage::query()->findOrFail($messageId);
        $this->canSee($user, $message);

        if ($group instanceof InternalChatGroup) {
            abort_unless((int) $message->group_id === (int) $group->id, 422);

            return;
        }

        $pair = [(int) $user->id, (int) ($recipient?->id ?? 0)];
        abort_unless(
            in_array((int) $message->user_id, $pair, true) && in_array((int) $message->recipient_id, $pair, true),
            422,
        );
    }

    private function groupReadThrough(User $user, InternalChatGroup $group): int
    {
        $cursors = DB::table('internal_chat_group_members')
            ->where('internal_chat_group_id', $group->id)
            ->where('user_id', '!=', $user->id)
            ->pluck('last_read_message_id');

        return $cursors->isEmpty() ? 0 : (int) $cursors->min();
    }

    private function typingKey(string $kind, int|string $id): string
    {
        return 'internal-chat-typing:'.$kind.':'.$id;
    }

    /**
     * @return list<string>
     */
    private function typingNames(string $key, User $viewer): array
    {
        $now = now()->getTimestamp();
        $names = [];

        foreach (Cache::get($key, []) as $id => $row) {
            if ((int) $id === (int) $viewer->id || (int) ($row['until'] ?? 0) < $now) {
                continue;
            }

            $names[] = (string) ($row['name'] ?? 'Teammate');
        }

        return $names;
    }

    private function preview(InternalMessage $message): string
    {
        $body = trim((string) $message->body);

        if ($body !== '') {
            return mb_substr(preg_replace('/\s+/', ' ', $body) ?? $body, 0, 140);
        }

        $file = $message->attachments()->first();

        return $file instanceof InternalMessageAttachment
            ? ($file->is_image ? 'Sent an image' : 'Sent '.$file->original_name)
            : 'New message';
    }

    private function safeName(string $name, string $extension): string
    {
        $base = basename(str_replace('\\', '/', $name));
        $base = preg_replace('/[^\p{L}\p{N}._ -]/u', '', $base) ?? '';
        $base = trim($base, ". \t");
        $extension = strtolower(preg_replace('/[^a-z0-9]/', '', $extension) ?? '');

        if ($base === '') {
            $base = 'file'.($extension !== '' ? '.'.$extension : '');
        }

        return mb_substr($base, 0, 120);
    }

    private function mimeFor(string $extension, string $uploaded): string
    {
        return match ($extension) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'pdf' => 'application/pdf',
            'txt' => 'text/plain',
            'csv' => 'text/csv',
            default => $uploaded !== '' ? $uploaded : 'application/octet-stream',
        };
    }

    private function safePath(string $path): bool
    {
        return str_starts_with($path, 'internal-chat/')
            && ! str_contains($path, '..')
            && ! str_contains($path, '\\');
    }
}
