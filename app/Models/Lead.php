<?php

namespace App\Models;

use App\Models\Concerns\HasUuidRouteKey;
use App\Models\Concerns\UsesLeadView;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Lead extends Model
{
    use HasUuidRouteKey;
    use UsesLeadView;

    public const STATUSES = [
        'new' => 'New',
        'introduction_sent' => 'Introduction sent',
        'waiting_drawings' => 'Waiting for drawings',
        'project' => 'Project started',
        'lost' => 'Lost',
    ];

    public const SOURCES = [
        'phone' => 'Phone',
        'email' => 'Email',
        'website' => 'Website',
        'referral' => 'Referral',
        'other' => 'Other',
    ];

    protected $fillable = [
        'user_id',
        'lead_sender_id',
        'project_id',
        'contractor_id',
        'contractor_contact_id',
        'introduction_template_id',
        'follow_up_template_id',
        'introduction_sent_at',
        'follow_up_sent_at',
        'introduction_sent_by_id',
        'follow_up_sent_by_id',
        'source',
        'job_name',
        'city',
        'information',
        'arrival_phone',
        'email_from',
        'email_sent_at',
        'email_to',
        'email_cc',
        'email_subject',
        'arrival_website',
        'referred_by',
        'arrival_detail',
        'message',
        'notes',
        'status',
        'received_on',
    ];

    protected function casts(): array
    {
        return [
            'received_on' => 'date',
            'email_sent_at' => 'datetime',
            'introduction_sent_at' => 'datetime',
            'follow_up_sent_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function introductionSender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'introduction_sent_by_id');
    }

    public function followUpSender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'follow_up_sent_by_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(LeadSender::class, 'lead_sender_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function contractor(): BelongsTo
    {
        return $this->belongsTo(Contractor::class);
    }

    public function contractorContact(): BelongsTo
    {
        return $this->belongsTo(ContractorContact::class);
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(LeadReminder::class)->orderBy('remind_at')->orderBy('id');
    }

    public function details(): HasMany
    {
        return $this->hasMany(LeadDetail::class)->orderBy('position')->orderBy('id');
    }

    public function requestItems(): HasMany
    {
        return $this->hasMany(LeadRequestItem::class)->orderBy('position')->orderBy('id');
    }
}
