<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class AuthorizeNetGateway
{
    public function configured(): bool
    {
        return $this->loginId() !== '' && $this->transactionKey() !== '' && $this->publicClientKey() !== '';
    }

    /**
     * Values the browser may see. The transaction key stays on the server.
     *
     * @return array{apiLoginId: string, clientKey: string, acceptJsUrl: string}
     */
    public function publicConfig(): array
    {
        return [
            'apiLoginId' => $this->loginId(),
            'clientKey' => $this->publicClientKey(),
            'acceptJsUrl' => $this->production()
                ? 'https://js.authorize.net/v1/Accept.js'
                : 'https://jstest.authorize.net/v1/Accept.js',
        ];
    }

    /**
     * @return array{customer_profile_id: string, payment_profile_id: string, brand: ?string, last4: ?string, exp_month: ?int, exp_year: ?int}
     */
    public function saveCard(string $merchantCustomerId, string $email, string $dataDescriptor, string $dataValue): array
    {
        $response = $this->post([
            'createCustomerProfileRequest' => [
                'merchantAuthentication' => $this->auth(),
                'profile' => [
                    'merchantCustomerId' => substr($merchantCustomerId, 0, 20),
                    'email' => $email,
                    'paymentProfiles' => [
                        'customerType' => 'business',
                        'payment' => [
                            'opaqueData' => [
                                'dataDescriptor' => $dataDescriptor,
                                'dataValue' => $dataValue,
                            ],
                        ],
                    ],
                ],
                'validationMode' => $this->production() ? 'liveMode' : 'testMode',
            ],
        ]);
        $this->assertOk($response);

        $profileId = (string) ($response['customerProfileId'] ?? '');
        $paymentId = (string) (($response['customerPaymentProfileIdList'][0] ?? ''));
        $card = $profileId !== '' && $paymentId !== '' ? $this->cardDetails($profileId, $paymentId) : [];

        return [
            'customer_profile_id' => $profileId,
            'payment_profile_id' => $paymentId,
            'brand' => $card['brand'] ?? null,
            'last4' => $card['last4'] ?? null,
            'exp_month' => $card['exp_month'] ?? null,
            'exp_year' => $card['exp_year'] ?? null,
        ];
    }

    public function deleteProfile(string $customerProfileId): void
    {
        if ($customerProfileId === '' || ! $this->configured()) {
            return;
        }

        $response = $this->post([
            'deleteCustomerProfileRequest' => [
                'merchantAuthentication' => $this->auth(),
                'customerProfileId' => $customerProfileId,
            ],
        ]);

        if (($response['messages']['resultCode'] ?? '') !== 'Ok') {
            $code = (string) ($response['messages']['message'][0]['code'] ?? '');

            if ($code !== 'E00040') {
                $this->assertOk($response);
            }
        }
    }

    /**
     * @return array{transaction_id: string, message: string}
     */
    public function charge(string $customerProfileId, string $paymentProfileId, string $amount, string $description): array
    {
        $response = $this->post([
            'createTransactionRequest' => [
                'merchantAuthentication' => $this->auth(),
                'transactionRequest' => [
                    'transactionType' => 'authCaptureTransaction',
                    'amount' => $amount,
                    'profile' => [
                        'customerProfileId' => $customerProfileId,
                        'paymentProfile' => [
                            'paymentProfileId' => $paymentProfileId,
                        ],
                    ],
                    'order' => [
                        'description' => substr($description, 0, 255),
                    ],
                ],
            ],
        ]);
        $this->assertOk($response);

        $transaction = $response['transactionResponse'] ?? [];
        $approved = (string) ($transaction['responseCode'] ?? '') === '1' && filled($transaction['transId'] ?? null);

        if (! $approved) {
            $reason = (string) ($transaction['errors'][0]['errorText'] ?? $transaction['messages'][0]['description'] ?? 'The card was declined.');

            throw ValidationException::withMessages(['amount' => $reason]);
        }

        return [
            'transaction_id' => (string) $transaction['transId'],
            'message' => (string) ($transaction['messages'][0]['description'] ?? 'Approved'),
        ];
    }

    public function webhookIsValid(string $body, string $header): bool
    {
        $key = trim((string) config('authorize_net.signature_key'));

        if ($key === '' || ! str_starts_with(strtolower($header), 'sha512=')) {
            return false;
        }

        $given = substr($header, 7);
        $secret = ctype_xdigit($key) && strlen($key) % 2 === 0 ? hex2bin($key) : $key;

        if ($secret === false || $secret === '') {
            return false;
        }

        return hash_equals(strtoupper(hash_hmac('sha512', $body, $secret)), strtoupper($given));
    }

    /**
     * @return array{brand: ?string, last4: ?string, exp_month: ?int, exp_year: ?int}
     */
    private function cardDetails(string $profileId, string $paymentId): array
    {
        $response = $this->post([
            'getCustomerPaymentProfileRequest' => [
                'merchantAuthentication' => $this->auth(),
                'customerProfileId' => $profileId,
                'customerPaymentProfileId' => $paymentId,
                'unmaskExpirationDate' => true,
            ],
        ]);

        $card = $response['paymentProfile']['payment']['creditCard'] ?? [];
        $number = preg_replace('/\D/', '', (string) ($card['cardNumber'] ?? '')) ?? '';
        $expiration = (string) ($card['expirationDate'] ?? '');
        $year = null;
        $month = null;

        if (preg_match('/^(\d{4})-(\d{2})$/', $expiration, $match)) {
            $year = (int) $match[1];
            $month = (int) $match[2];
        }

        return [
            'brand' => filled($card['cardType'] ?? null) ? (string) $card['cardType'] : null,
            'last4' => strlen($number) >= 4 ? substr($number, -4) : null,
            'exp_month' => $month,
            'exp_year' => $year,
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function post(array $body): array
    {
        try {
            $response = Http::timeout(30)
                ->acceptJson()
                ->post($this->endpoint(), $body);
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'card' => 'Authorize.net could not be reached.',
            ]);
        }

        $decoded = json_decode(ltrim($response->body(), "\xEF\xBB\xBF"), true);

        if (! is_array($decoded)) {
            throw ValidationException::withMessages([
                'card' => 'Authorize.net did not return a payment result.',
            ]);
        }

        return $decoded;
    }

    /**
     * @param  array<string, mixed>  $response
     */
    private function assertOk(array $response): void
    {
        if (($response['messages']['resultCode'] ?? '') === 'Ok') {
            return;
        }

        $text = (string) ($response['messages']['message'][0]['text'] ?? 'Authorize.net rejected the card.');

        throw ValidationException::withMessages(['card' => $text]);
    }

    /**
     * @return array{name: string, transactionKey: string}
     */
    private function auth(): array
    {
        return [
            'name' => $this->loginId(),
            'transactionKey' => $this->transactionKey(),
        ];
    }

    private function endpoint(): string
    {
        return $this->production()
            ? 'https://api.authorize.net/xml/v1/request.api'
            : 'https://apitest.authorize.net/xml/v1/request.api';
    }

    private function production(): bool
    {
        return config('authorize_net.environment') === 'production';
    }

    private function loginId(): string
    {
        return trim((string) config('authorize_net.api_login_id'));
    }

    private function transactionKey(): string
    {
        return trim((string) config('authorize_net.transaction_key'));
    }

    private function publicClientKey(): string
    {
        return trim((string) config('authorize_net.public_client_key'));
    }
}
