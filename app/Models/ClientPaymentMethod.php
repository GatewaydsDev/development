<?php

namespace App\Models;

use App\Casts\SafeEncrypted;
use App\Models\Concerns\HasUuidRouteKey;
use App\Models\Concerns\UsesClientPaymentView;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClientPaymentMethod extends Model
{
    use HasUuidRouteKey;
    use UsesClientPaymentView;

    protected $fillable = [
        'client_company_id',
        'user_id',
        'customer_profile_id',
        'payment_profile_id',
        'brand',
        'last4',
        'exp_month',
        'exp_year',
    ];

    protected function casts(): array
    {
        return [
            'customer_profile_id' => SafeEncrypted::class,
            'payment_profile_id' => SafeEncrypted::class,
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(ClientCompany::class, 'client_company_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
