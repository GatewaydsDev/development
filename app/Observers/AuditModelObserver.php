<?php

namespace App\Observers;

use App\Models\UserActivity;
use App\Services\UserActivityLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class AuditModelObserver
{
    public function created(Model $model): void
    {
        $this->log($model, UserActivity::TYPE_RECORD_CREATED, 'created');
    }

    public function updated(Model $model): void
    {
        $changes = app(UserActivityLogger::class)->changedAttributes($model);
        $secrets = array_values(array_intersect(
            array_keys($model->getChanges()),
            ['password', 'remember_token', 'microsoft_client_secret'],
        ));

        if ($changes === [] && $secrets === []) {
            return;
        }

        $permissionKeys = [
            'level_id',
            'role',
            'permission_overrides',
            'mobile_permission_overrides',
            'permissions',
            'mobile_permissions',
            'is_master',
        ];
        $permissionChanges = array_intersect_key($changes, array_flip($permissionKeys));
        $otherChanges = array_diff_key($changes, $permissionChanges);
        $actorId = Auth::id();

        if ($permissionChanges !== []) {
            $this->log($model, UserActivity::TYPE_PERMISSION_CHANGED, 'changed access for', [
                'changes' => $permissionChanges,
                'actor_id' => is_numeric($actorId) ? (int) $actorId : null,
            ]);
        }

        if ($otherChanges !== [] || $secrets !== []) {
            $this->log($model, UserActivity::TYPE_RECORD_UPDATED, 'updated', array_filter([
                'changes' => $otherChanges === [] ? null : $otherChanges,
                'secrets_changed' => $secrets === [] ? null : $secrets,
                'actor_id' => is_numeric($actorId) ? (int) $actorId : null,
            ], fn (mixed $value): bool => $value !== null));
        }
    }

    public function deleted(Model $model): void
    {
        $this->log($model, UserActivity::TYPE_RECORD_DELETED, 'deleted');
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function log(Model $model, string $eventType, string $verb, array $metadata = []): void
    {
        $user = Auth::user();

        if (! $user || $model instanceof UserActivity) {
            return;
        }

        $label = $this->modelLabel($model);
        $recordName = $this->recordName($model);

        app(UserActivityLogger::class)->log(
            user: $user,
            eventType: $eventType,
            action: "{$verb} {$label}",
            description: $recordName
                ? "{$user->name} {$verb} {$label} {$recordName}."
                : "{$user->name} {$verb} a {$label} record.",
            subject: $model,
            metadata: $metadata,
        );
    }

    private function modelLabel(Model $model): string
    {
        return Str::of(class_basename($model))
            ->headline()
            ->lower()
            ->toString();
    }

    private function recordName(Model $model): ?string
    {
        foreach (['name', 'full_name', 'email', 'project_number'] as $attribute) {
            $value = $model->getAttribute($attribute);

            if (filled($value)) {
                return (string) $value;
            }
        }

        return $model->getKey() ? '#'.$model->getKey() : null;
    }
}
