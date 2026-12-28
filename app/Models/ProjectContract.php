<?php

namespace App\Models;

use App\Models\Concerns\HasUuidRouteKey;
use App\Models\Concerns\UsesProjectContractView;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectContract extends Model
{
    use HasUuidRouteKey;
    use UsesProjectContractView;

    public const STATUSES = [
        'draft' => 'Draft',
        'signed' => 'Signed',
    ];

    protected $fillable = [
        'project_id',
        'user_id',
        'title',
        'status',
        'signed_on',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'signed_on' => 'date',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function terms(): HasMany
    {
        return $this->hasMany(ClientPaymentTerm::class)->orderBy('due_on')->orderBy('id');
    }
}
