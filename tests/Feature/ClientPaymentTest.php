<?php

use App\Models\ClientCompany;
use App\Models\ClientPayment;
use App\Models\ClientPaymentMethod;
use App\Models\User;
use App\Models\UserLevel;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

function paymentLevel(string $name): UserLevel
{
    $level = UserLevel::firstOrCreate(['name' => $name]);
    $level->forceFill(['permissions' => $level->defaultPermissions()])->save();

    return $level;
}

function paymentMember(ClientCompany $company, bool $manager = true): User
{
    $user = User::factory()->create([
        'level_id' => paymentLevel($manager ? UserLevel::CLIENT_MANAGER : UserLevel::CLIENT)->id,
    ]);
    $company->users()->attach($user->id, ['is_master' => false, 'all_projects' => true]);

    return $user;
}

function paymentConfigured(): void
{
    config([
        'authorize_net.api_login_id' => 'login',
        'authorize_net.transaction_key' => 'secret',
        'authorize_net.public_client_key' => 'public',
        'authorize_net.signature_key' => bin2hex('webhook-secret'),
        'authorize_net.environment' => 'sandbox',
    ]);
}

test('a client manager can open the payments page', function () {
    $company = ClientCompany::create(['name' => 'Acme']);
    $manager = paymentMember($company);

    $this->actingAs($manager)
        ->get(route('portal.payments.show'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Portal/Payments')
            ->where('company', 'Acme')
            ->where('method', null)
            ->where('payments', []));
});

test('a client viewer cannot open payments', function () {
    $company = ClientCompany::create(['name' => 'Acme']);
    $viewer = paymentMember($company, false);

    $this->actingAs($viewer)->get(route('portal.payments.show'))->assertForbidden();
});

test('a client manager saves a card and pays through authorize.net', function () {
    paymentConfigured();
    $company = ClientCompany::create(['name' => 'Acme']);
    $manager = paymentMember($company);

    Http::fake(function ($request) {
        $body = $request->body();

        if (str_contains($body, 'createCustomerProfileRequest')) {
            return Http::response([
                'messages' => ['resultCode' => 'Ok'],
                'customerProfileId' => '999',
                'customerPaymentProfileIdList' => ['888'],
            ]);
        }

        if (str_contains($body, 'getCustomerPaymentProfileRequest')) {
            return Http::response([
                'messages' => ['resultCode' => 'Ok'],
                'paymentProfile' => [
                    'payment' => [
                        'creditCard' => [
                            'cardNumber' => 'XXXX1111',
                            'expirationDate' => '2030-12',
                            'cardType' => 'Visa',
                        ],
                    ],
                ],
            ]);
        }

        if (str_contains($body, 'createTransactionRequest')) {
            return Http::response([
                'messages' => ['resultCode' => 'Ok'],
                'transactionResponse' => [
                    'responseCode' => '1',
                    'transId' => 'txn-1',
                    'messages' => [['description' => 'Approved']],
                ],
            ]);
        }

        return Http::response(['messages' => ['resultCode' => 'Ok']]);
    });

    $this->actingAs($manager)
        ->post(route('portal.payments.method.store'), [
            'data_descriptor' => 'COMMON.ACCEPT.INAPP.PAYMENT',
            'data_value' => 'opaque-token',
        ])
        ->assertRedirect();

    $method = ClientPaymentMethod::query()->first();

    expect($method)->not->toBeNull()
        ->and($method?->brand)->toBe('Visa')
        ->and($method?->last4)->toBe('1111')
        ->and($method?->customer_profile_id)->toBe('999');

    $this->actingAs($manager)
        ->post(route('portal.payments.store'), [
            'amount' => '25.50',
            'description' => 'Door deposit',
        ])
        ->assertRedirect();

    $payment = ClientPayment::query()->first();

    expect($payment?->status)->toBe('paid')
        ->and($payment?->transaction_id)->toBe('txn-1')
        ->and((float) $payment?->amount)->toBe(25.5);
});

test('authorize.net can confirm a payment', function () {
    paymentConfigured();
    $company = ClientCompany::create(['name' => 'Acme']);
    $manager = paymentMember($company);
    $payment = ClientPayment::query()->create([
        'client_company_id' => $company->id,
        'user_id' => $manager->id,
        'amount' => '10.00',
        'description' => 'Deposit',
        'status' => 'pending',
        'transaction_id' => 'txn-9',
    ]);
    $body = json_encode([
        'eventType' => 'net.authorize.payment.authcapture.created',
        'payload' => ['id' => 'txn-9', 'responseCode' => 1],
    ], JSON_THROW_ON_ERROR);
    $signature = hash_hmac('sha512', $body, 'webhook-secret');

    $this->call('POST', route('authorize-net.webhook'), [], [], [], [
        'HTTP_X_ANET_SIGNATURE' => 'sha512='.$signature,
        'CONTENT_TYPE' => 'application/json',
    ], $body)->assertOk();

    expect($payment->fresh()?->status)->toBe('paid');
});
