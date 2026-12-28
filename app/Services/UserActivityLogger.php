<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserActivity;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class UserActivityLogger
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function log(
        User $user,
        string $eventType,
        string $action,
        ?string $description = null,
        ?Request $request = null,
        ?Model $subject = null,
        array $metadata = [],
        ?string $pageName = null,
    ): ?UserActivity {
        return $this->write(
            $user,
            $eventType,
            $action,
            $description,
            $request ?? request(),
            $subject,
            $metadata,
            $pageName,
        );
    }

    public function logFailedLogin(?User $user, Request $request, ?string $description = null): void
    {
        $email = Str::limit((string) $request->input('email', $user?->email ?? ''), 255, '');

        $this->logLoginAttempt(
            $user,
            $request,
            'failed sign-in',
            $description ?? ($email === '' ? 'Failed sign-in.' : "Failed sign-in for {$email}."),
            [
                'email' => $email,
                'identifier' => $email,
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function logLoginAttempt(
        ?User $user,
        Request $request,
        string $action,
        string $description,
        array $metadata = [],
    ): void {
        $email = Str::limit(strtolower(trim((string) ($metadata['email'] ?? $request->input('email') ?? $user?->email ?? ''))), 255, '');

        $this->write(
            user: $user,
            eventType: UserActivity::TYPE_LOGIN,
            action: $action,
            description: $description,
            request: $request,
            metadata: array_merge([
                'email' => $email,
                'identifier' => $email,
            ], $metadata),
            pageName: 'Login',
        );
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function logAnonymous(
        ?User $user,
        string $eventType,
        string $action,
        ?string $description = null,
        ?Request $request = null,
        array $metadata = [],
        ?string $pageName = null,
    ): ?UserActivity {
        return $this->write(
            $user,
            $eventType,
            $action,
            $description,
            $request ?? request(),
            null,
            $metadata,
            $pageName,
        );
    }

    /**
     * @param  list<string>  $recipients
     * @param  array<string, mixed>  $metadata
     */
    public function logEmail(
        ?User $actor,
        array $recipients,
        string $subjectLine,
        ?string $template = null,
        ?Model $record = null,
        ?string $recordType = null,
        int|string|null $recordId = null,
        array $metadata = [],
        ?string $action = null,
        ?Request $request = null,
    ): ?UserActivity {
        $recipients = $this->mailAddresses($recipients);
        $subjectLine = Str::limit(trim($subjectLine), 255, '');
        $recordId = is_numeric($recordId) ? (int) $recordId : (is_numeric($record?->getKey()) ? (int) $record->getKey() : null);

        return $this->write(
            user: $actor ?? (Auth::user() instanceof User ? Auth::user() : null),
            eventType: UserActivity::TYPE_EMAIL_SENT,
            action: $action ?? 'sent email',
            description: $subjectLine === ''
                ? 'Sent an email'.($recipients === [] ? '.' : ' to '.implode(', ', array_slice($recipients, 0, 3)).'.')
                : 'Sent "'.$subjectLine.'"'.($recipients === [] ? '.' : ' to '.implode(', ', array_slice($recipients, 0, 3)).'.'),
            request: $request ?? request(),
            subject: $record,
            metadata: array_filter([
                ...$metadata,
                'recipients' => $recipients,
                'subject' => $subjectLine,
                'template' => $template,
                'record_type' => $record ? $record::class : $recordType,
                'record_id' => $recordId,
            ], fn (mixed $value): bool => $value !== null && $value !== '' && $value !== []),
            pageName: 'Email',
        );
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function logSms(?User $user, string $action, string $description, array $metadata = []): ?UserActivity
    {
        unset($metadata['to'], $metadata['from'], $metadata['phone'], $metadata['body'], $metadata['message']);

        if (isset($metadata['phone_mask'])) {
            $metadata['phone_mask'] = PhoneNumber::mask((string) $metadata['phone_mask']);
        }

        return $this->write(
            user: $user,
            eventType: UserActivity::TYPE_SMS,
            action: $action,
            description: $description,
            request: request(),
            metadata: $metadata,
            pageName: 'SMS',
        );
    }

    public function logFileAccess(
        ?User $user,
        Request $request,
        string $mode = 'preview',
        ?Model $record = null,
        array $metadata = [],
    ): ?UserActivity {
        if (! $user instanceof User) {
            return null;
        }

        $download = $mode === 'download';
        $recordId = is_numeric($record?->getKey()) ? (int) $record->getKey() : null;

        return $this->log(
            user: $user,
            eventType: UserActivity::TYPE_FILE_ACCESS,
            action: $download ? 'downloaded file' : 'previewed file',
            description: $record
                ? class_basename($record).' #'.$record->getKey()
                : ($download ? 'Downloaded a private file.' : 'Previewed a private file.'),
            request: $request,
            subject: $record,
            metadata: array_filter([
                ...$metadata,
                'record_type' => $record ? $record::class : ($metadata['record_type'] ?? null),
                'record_id' => $recordId ?? ($metadata['record_id'] ?? null),
            ], fn (mixed $value): bool => $value !== null && $value !== ''),
            pageName: 'Files',
        );
    }

    private function recordId(mixed $id): ?int
    {
        return is_numeric($id) ? (int) $id : null;
    }

    /**
     * @param  list<string>  $addresses
     * @return list<string>
     */
    private function mailAddresses(array $addresses): array
    {
        $clean = [];

        foreach ($addresses as $address) {
            $address = Str::limit(strtolower(trim((string) $address)), 255, '');

            if ($address !== '') {
                $clean[] = $address;
            }
        }

        return array_slice(array_values(array_unique($clean)), 0, 20);
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function write(
        ?User $user,
        string $eventType,
        string $action,
        ?string $description,
        Request $request,
        ?Model $subject = null,
        array $metadata = [],
        ?string $pageName = null,
    ): ?UserActivity {
        if (DB::getDefaultConnection() === 'gateway_setup' || ! Schema::hasTable('user_activities')) {
            return null;
        }

        $metadata = $this->withImpersonator($request, $metadata);
        $description = $this->withImpersonatorDescription($description, $metadata);

        return UserActivity::create([
            'user_id' => $user?->id,
            'event_type' => $eventType,
            'action' => $action,
            'page_name' => $pageName ?? $this->pageName($request),
            'description' => $description,
            'subject_type' => $subject ? $subject::class : (is_string($metadata['record_type'] ?? null) ? $metadata['record_type'] : null),
            'subject_id' => $this->recordId($subject?->getKey() ?? ($metadata['record_id'] ?? null)),
            'route_name' => $request->route()?->getName(),
            'method' => $request->method(),
            'path' => Str::limit($request->path(), 255, ''),
            'url' => Str::limit($request->fullUrl(), 2048, ''),
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 1000, ''),
            'metadata' => $metadata === [] ? null : $metadata,
            'occurred_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    private function withImpersonator(Request $request, array $metadata): array
    {
        $impersonatorId = $request->hasSession() ? $request->session()->get('impersonator_id') : null;

        if (! is_numeric($impersonatorId)) {
            return $metadata;
        }

        $impersonator = User::query()->find((int) $impersonatorId);

        if (! $impersonator instanceof User) {
            return $metadata;
        }

        $metadata['impersonated'] = true;
        $metadata['impersonator_id'] ??= $impersonator->id;
        $metadata['impersonator_name'] ??= $impersonator->name;
        $metadata['impersonator_email'] ??= $impersonator->email;

        return $metadata;
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function withImpersonatorDescription(?string $description, array $metadata): ?string
    {
        $name = trim((string) ($metadata['impersonator_name'] ?? ''));

        if ($name === '') {
            return $description;
        }

        $note = "Impersonated by {$name}.";

        if ($description !== null && str_contains($description, $note)) {
            return $description;
        }

        return trim(($description ?? '').' '.$note);
    }

    public function pageName(Request $request): ?string
    {
        $routeName = $request->route()?->getName();

        if (! $routeName) {
            return null;
        }

        $customNames = [
            'home' => 'Home',
            'dashboard' => 'Dashboard',
            'profile.edit' => 'Profile',
            'admin.company.show' => 'Company profile',
            'admin.account.edit' => 'Account settings',
            'admin.access-control.edit' => 'Access control',
            'admin.user-activities.index' => 'User activity audit',
        ];

        if (isset($customNames[$routeName])) {
            return $customNames[$routeName];
        }

        return Str::of($routeName)
            ->replace('admin.', '')
            ->replace('.', ' ')
            ->replace('-', ' ')
            ->title()
            ->toString();
    }

    /**
     * @return array<string, mixed>
     */
    public function changedAttributes(Model $model): array
    {
        return collect($model->getChanges())
            ->except([
                'updated_at',
                'created_at',
                'remember_token',
                'password',
                'microsoft_client_secret',
            ])
            ->map(fn (mixed $value, string $key): array => [
                'from' => Arr::get($model->getOriginal(), $key),
                'to' => $value,
            ])
            ->all();
    }
}
