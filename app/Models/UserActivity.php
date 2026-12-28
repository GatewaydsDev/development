<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

class UserActivity extends Model
{
    public const TYPE_LOGIN = 'login';

    public const TYPE_PAGE_VIEW = 'page_view';

    public const TYPE_RECORD_CREATED = 'record_created';

    public const TYPE_RECORD_UPDATED = 'record_updated';

    public const TYPE_RECORD_DELETED = 'record_deleted';

    public const TYPE_PERMISSION_CHANGED = 'permission_changed';

    public const TYPE_EMAIL_SENT = 'email_sent';

    public const TYPE_FILE_ACCESS = 'file_access';

    public const TYPE_ACCESS_DENIED = 'access_denied';

    public const TYPE_SMS = 'sms';

    public const TYPE_PASSWORD_RESET = 'password_reset';

    /**
     * The retention job sets this while it copies old rows into the archive.
     */
    public static bool $archiving = false;

    protected $fillable = [
        'user_id',
        'event_type',
        'action',
        'page_name',
        'description',
        'subject_type',
        'subject_id',
        'route_name',
        'method',
        'path',
        'url',
        'ip_address',
        'user_agent',
        'metadata',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public static function whileArchiving(callable $callback): mixed
    {
        $previous = self::$archiving;
        self::$archiving = true;

        try {
            return $callback();
        } finally {
            self::$archiving = $previous;
        }
    }

    protected function performUpdate(Builder $query)
    {
        throw new RuntimeException('Activity audit records cannot be changed.');
    }

    public function delete()
    {
        if (! self::$archiving) {
            throw new RuntimeException('Activity audit records cannot be removed.');
        }

        return parent::delete();
    }
}
