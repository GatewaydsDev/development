<?php

namespace App\Models;

use App\Models\ContactDirectory\ContactDirectoryContact;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TakeoffSupplierRequest extends Model
{
    protected $fillable = [
        'takeoff_id',
        'contact_id',
        'subject',
        'body',
        'recipients',
        'sent_by',
        'mail_delivered',
    ];

    protected function casts(): array
    {
        return [
            'recipients' => 'array',
            'mail_delivered' => 'boolean',
        ];
    }

    public function takeoff(): BelongsTo
    {
        return $this->belongsTo(Takeoff::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(ContactDirectoryContact::class, 'contact_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }
}
