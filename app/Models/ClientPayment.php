<?php

namespace App\Models;

use App\Models\Concerns\HasUuidRouteKey;
use App\Models\Concerns\UsesClientPaymentView;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClientPayment extends Model
{
    use HasUuidRouteKey;
    use UsesClientPaymentView;

    protected $fillable = [
        'client_company_id',
        'client_payment_method_id',
        'client_payment_term_id',
        'user_id',
        'amount',
        'description',
        'status',
        'transaction_id',
        'message',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(ClientCompany::class, 'client_company_id');
    }

    public function method(): BelongsTo
    {
        return $this->belongsTo(ClientPaymentMethod::class, 'client_payment_method_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
