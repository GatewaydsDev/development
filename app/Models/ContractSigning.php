<?php

namespace App\Models;

use App\Models\ContactDirectory\EmailTemplate;
use App\Models\Concerns\HasUuidRouteKey;
use App\Models\Concerns\UsesContractSigningView;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContractSigning extends Model
{
    use HasUuidRouteKey;
    use UsesContractSigningView;

    public const STATUSES = [
        'draft' => 'Draft',
        'sent' => 'Sent',
        'signed' => 'Signed',
    ];

    public const DEFAULT_EMAIL_SUBJECT = 'Contract to sign: {{contract_title}}';

    public const DEFAULT_EMAIL_BODY = '<p>Hi {{recipient_name}},</p><p>{{company_name}} has a contract ready for you to review and sign: {{contract_title}}.</p><p>The page includes the payment terms and the terms and conditions.</p><p><a href="{{contract_link}}">Open the contract</a></p>';

    public const DEFAULT_CONDITIONS = <<<'TEXT'
1. Scope. The work is the door, frame, and hardware scope for this job. A change after signing needs a written change order and may change the price.

2. Price and payment. The payment terms listed on this contract are the amounts and dates to be paid. A term marked automatic is charged to the card on file on its due date.

3. Schedule. Work is released after the first payment term is received and the drawings for this job are approved.

4. Warranty. Installed products are covered against defects in material and workmanship for one year from completion. Misuse, alteration, or damage by another trade is not covered.

5. Cancellation. If the customer cancels after materials are ordered, the customer pays for those materials and for the work already performed.
TEXT;

    protected $fillable = [
        'project_control_id',
        'project_contract_id',
        'user_id',
        'email_template_id',
        'recipient_name',
        'recipient_email',
        'title',
        'email_subject',
        'email_body',
        'conditions',
        'payment_terms',
        'status',
        'sent_at',
        'signed_at',
        'signer_name',
        'signature',
    ];

    protected function casts(): array
    {
        return [
            'payment_terms' => 'array',
            'sent_at' => 'datetime',
            'signed_at' => 'datetime',
        ];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(ProjectControl::class, 'project_control_id');
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(ProjectContract::class, 'project_contract_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function emailTemplate(): BelongsTo
    {
        return $this->belongsTo(EmailTemplate::class);
    }
}
