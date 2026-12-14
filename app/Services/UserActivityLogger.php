<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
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

    public function logFailedLogin(?User $user, Request $request): void
    {
        $email = Str::limit((string) $request->input('email'), 255, '');

        $this->write(
            user: $user,
            eventType: UserActivity::TYPE_LOGIN,
            action: 'failed sign-in',
            description: $email === '' ? 'Failed sign-in.' : "Failed sign-in for {$email}.",
            request: $request,
            metadata: $email === '' ? [] : ['email' => $email],
            pageName: 'Login',
        );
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
        if (! Schema::hasTable('user_activities')) {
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
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject?->getKey(),
            'route_name' => $request->route()?->getName(),
            'method' => $request->method(),
            'path' => $request->path(),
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
            ->except(['updated_at', 'created_at', 'remember_token', 'password'])
            ->map(fn (mixed $value, string $key): array => [
                'from' => Arr::get($model->getOriginal(), $key),
                'to' => $value,
            ])
            ->all();
    }
}
