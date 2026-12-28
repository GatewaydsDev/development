<?php

namespace App\Services;

use App\Models\ClientPayment;
use App\Models\ClientPaymentMethod;
use App\Models\ClientPaymentTerm;
use Illuminate\Validation\ValidationException;

class ClientTermCharger
{
    public function __construct(private AuthorizeNetGateway $gateway) {}

    public function chargeDue(): int
    {
        if (! $this->gateway->configured()) {
            return 0;
        }

        $charged = 0;
        $terms = ClientPaymentTerm::query()
            ->where('automatic', true)
            ->where('status', 'scheduled')
            ->whereDate('due_on', '<=', today())
            ->whereHas('contract', fn ($query) => $query->where('status', 'signed'))
            ->orderBy('due_on')
            ->orderBy('id')
            ->get();

        foreach ($terms as $term) {
            try {
                if ($this->charge($term)) {
                    $charged++;
                }
            } catch (ValidationException) {
                // The term is already marked failed. Keep going through the rest.
            }
        }

        return $charged;
    }

    public function charge(ClientPaymentTerm $term): bool
    {
        $claimed = ClientPaymentTerm::query()
            ->whereKey($term->id)
            ->whereIn('status', ['scheduled', 'failed'])
            ->update(['status' => 'processing', 'message' => null]);

        if ($claimed === 0) {
            return false;
        }

        $method = ClientPaymentMethod::query()
            ->where('client_company_id', $term->client_company_id)
            ->first();

        if (! $method || ! $this->gateway->configured()) {
            $term->update([
                'status' => 'scheduled',
                'message' => 'Save a card before this term can be charged.',
            ]);

            throw ValidationException::withMessages([
                'terms' => 'Save a card before making a payment.',
            ]);
        }

        $amount = number_format((float) $term->amount, 2, '.', '');

        try {
            $result = $this->gateway->charge(
                $method->customer_profile_id,
                $method->payment_profile_id,
                $amount,
                $term->label,
            );
        } catch (ValidationException $exception) {
            $term->update([
                'status' => 'failed',
                'message' => collect($exception->errors())->flatten()->first() ?: 'The card was declined.',
            ]);

            throw ValidationException::withMessages([
                'terms' => $term->message,
            ]);
        }

        $payment = ClientPayment::query()->create([
            'client_company_id' => $term->client_company_id,
            'client_payment_method_id' => $method->id,
            'client_payment_term_id' => $term->id,
            'user_id' => $term->user_id,
            'amount' => $amount,
            'description' => $term->label,
            'status' => 'paid',
            'transaction_id' => $result['transaction_id'],
            'message' => $result['message'],
        ]);

        $term->update([
            'status' => 'paid',
            'message' => $payment->message,
        ]);

        return true;
    }
}
