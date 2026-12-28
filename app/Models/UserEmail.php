<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class UserEmail extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'email',
        'is_primary',
        'is_two_factor',
    ];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'is_two_factor' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
