<?php

namespace App\Models;

use App\Casts\SafeEncrypted;
use App\Models\Concerns\HasUuidRouteKey;
use Illuminate\Database\Eloquent\Model;

class MicrosoftAccount extends Model
{
    use HasUuidRouteKey;

    protected $fillable = [
        'uuid',
        'username',
        'mailbox',
        'tenant_id',
        'client_id',
        'client_secret_id',
        'client_secret',
        'last_tested_at',
        'last_test_ok',
        'last_test_message',
        'graph_metadata',
    ];

    protected $hidden = [
        'client_secret',
    ];

    protected function casts(): array
    {
        return [
            'client_secret' => SafeEncrypted::class,
            'last_tested_at' => 'datetime',
            'last_test_ok' => 'boolean',
            'graph_metadata' => 'array',
        ];
    }
}
