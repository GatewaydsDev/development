<?php

namespace App\Models;

use App\Models\Concerns\HasUuidRouteKey;
use App\Models\Concerns\UsesDailyOshaMeetingView;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DailyOshaMeeting extends Model
{
    use HasUuidRouteKey, UsesDailyOshaMeetingView;

    protected $table = 'daily_osha_meetings';

    protected $fillable = [
        'meeting_date',
        'meeting_time',
        'project_id',
        'foreman_id',
        'osha_section_id',
        'installation_type',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'meeting_date' => 'date',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function foreman(): BelongsTo
    {
        return $this->belongsTo(User::class, 'foreman_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(OshaSection::class, 'osha_section_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function attendees(): HasMany
    {
        return $this->hasMany(DailyOshaMeetingAttendee::class);
    }
}
