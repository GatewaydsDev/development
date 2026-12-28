<?php

namespace App\Models;

use App\Models\Concerns\HasUuidRouteKey;
use App\Models\Concerns\UsesDailyOshaMeetingView;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DailyOshaMeetingAttendee extends Model
{
    use HasUuidRouteKey, UsesDailyOshaMeetingView;

    protected $table = 'daily_osha_meeting_attendees';

    protected $fillable = [
        'daily_osha_meeting_id',
        'sort_order',
        'employee_id',
        'employee_name',
        'signature_data',
        'signed_at',
    ];

    protected function casts(): array
    {
        return [
            'signed_at' => 'datetime',
        ];
    }

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(DailyOshaMeeting::class, 'daily_osha_meeting_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
