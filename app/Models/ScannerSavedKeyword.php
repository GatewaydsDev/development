<?php

namespace App\Models;

use App\Models\Concerns\UsesScannerView;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScannerSavedKeyword extends Model
{
    use UsesScannerView;

    protected $fillable = [
        'user_id',
        'kind',
        'words',
    ];

    protected function casts(): array
    {
        return [
            'words' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
