<?php

namespace App\Http\Controllers;

use App\Models\ClientCompany;
use App\Models\ClientPayment;
use App\Models\ClientPaymentMethod;
use App\Models\ClientPaymentTerm;
use App\Models\User;
use App\Services\AuthorizeNetGateway;
use App\Services\ClientTermCharger;
use App\Support\ClientPaymentViews;
use App\Support\ClientPortalAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ClientPaymentController extends Controller
{
    public function show(Request $request): Response
    {
        [$user, $company] = $this->context($request);
        $gateway = app(AuthorizeNetGateway::class);
        $method = $this->method($company);

        return Inertia::render('Portal/Payments', [
            'company' => $company->name,
            'configured' => $gateway->configured(),
            'accept' => $gateway->configured() ? $gateway->publicConfig() : null,
            'method' => $method,
            'terms' => $this->terms($company),
            'payments' => $this->payments($company),
        ]);
    }

    public function storeMethod(Request $request, AuthorizeNetGateway $gateway): RedirectResponse
    {
        [$user, $company] = $this->context($request);
        $this->assertConfigured($gateway);

        $data = $request->validate([
            'data_descriptor' => ['required', 'string', 'max:255'],
            'data_value' => ['required', 'string', 'max:20000'],
        ]);

        $existing = ClientPaymentMethod::query()->where('client_company_id', $company->id)->first();

        if ($existing) {
            $gateway->deleteProfile($existing->customer_profile_id);
            $existing->delete();
        }

        $saved = $gateway->saveCard(
            'c'.$company->id.'-'.now()->timestamp,
            (string) $user->email,
            $data['data_descriptor'],
            $data['data_value'],
        );

        ClientPaymentMethod::query()->create([
            'client_company_id' => $company->id,
            'user_id' => $user->id,
            ...$saved,
        ]);

        return back()->with('success', 'Card saved.');
    }

    public function destroyMethod(Request $request, AuthorizeNetGateway $gateway): RedirectResponse
    {
        [, $company] = $this->context($request);
        $method = ClientPaymentMethod::query()->where('client_company_id', $company->id)->first();

        if ($method) {
            $gateway->deleteProfile($method->customer_profile_id);
            $method->delete();
        }

        return back()->with('success', 'Card removed.');
    }

    public function storePayment(Request $request, AuthorizeNetGateway $gateway): RedirectResponse
    {
        [$user, $company] = $this->context($request);
        $this->assertConfigured($gateway);

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999.99'],
            'description' => ['required', 'string', 'max:255'],
        ]);

        $method = ClientPaymentMethod::query()->where('client_company_id', $company->id)->first();

        if (! $method) {
            throw ValidationException::withMessages([
                'amount' => 'Save a card before making a payment.',
            ]);
        }

        $amount = number_format((float) $data['amount'], 2, '.', '');
        $result = $gateway->charge(
            $method->customer_profile_id,
            $method->payment_profile_id,
            $amount,
            $data['description'],
        );

        ClientPayment::query()->create([
            'client_company_id' => $company->id,
            'client_payment_method_id' => $method->id,
            'user_id' => $user->id,
            'amount' => $amount,
            'description' => trim($data['description']),
            'status' => 'paid',
            'transaction_id' => $result['transaction_id'],
            'message' => $result['message'],
        ]);

        return back()->with('success', 'Payment sent.');
    }

    public function updateTerm(Request $request, ClientPaymentTerm $term): RedirectResponse
    {
        [, $company] = $this->context($request);
        $term = $this->ownedTerm($company, $term);

        if (! in_array($term->status, ['scheduled', 'failed'], true)) {
            throw ValidationException::withMessages([
                'terms' => 'A paid term cannot be changed.',
            ]);
        }

        $term->update([
            'automatic' => $request->boolean('automatic'),
        ]);

        return back()->with('success', $term->automatic ? 'This term will be charged on its due date.' : 'Automatic charge turned off.');
    }

    public function payTerm(Request $request, ClientPaymentTerm $term, ClientTermCharger $charger): RedirectResponse
    {
        [, $company] = $this->context($request);
        $term = $this->ownedTerm($company, $term);
        $this->assertConfigured(app(AuthorizeNetGateway::class));

        if (! in_array($term->status, ['scheduled', 'failed'], true)) {
            throw ValidationException::withMessages([
                'terms' => 'This term is already paid.',
            ]);
        }

        $charger->charge($term);

        return back()->with('success', 'Payment sent.');
    }

    public function webhook(Request $request, AuthorizeNetGateway $gateway): HttpResponse
    {
        $body = $request->getContent();
        $header = (string) $request->header('X-ANET-Signature', '');

        if (! $gateway->webhookIsValid($body, $header)) {
            abort(401);
        }

        $payload = json_decode($body, true);
        $transactionId = (string) ($payload['payload']['id'] ?? '');
        $approved = (int) ($payload['payload']['responseCode'] ?? 0) === 1;

        if ($transactionId !== '') {
            ClientPayment::query()
                ->where('transaction_id', $transactionId)
                ->where('status', '!=', 'paid')
                ->update([
                    'status' => $approved ? 'paid' : 'failed',
                    'message' => $approved ? 'Approved' : 'Declined',
                ]);
        }

        return response('ok');
    }

    /**
     * @return array{0: User, 1: ClientCompany}
     */
    private function context(Request $request): array
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->usesClientManagerMenu(), 403);

        $company = ClientPortalAccess::company($user);
        abort_unless($company instanceof ClientCompany, 403);

        return [$user, $company];
    }

    private function assertConfigured(AuthorizeNetGateway $gateway): void
    {
        if (! $gateway->configured()) {
            throw ValidationException::withMessages([
                'card' => 'Authorize.net is not configured yet.',
            ]);
        }
    }

    /**
     * @return array{brand: ?string, last4: ?string, exp_month: ?int, exp_year: ?int}|null
     */
    private function method(ClientCompany $company): ?array
    {
        $method = ClientPaymentMethod::query()->where('client_company_id', $company->id)->first();

        if (! $method) {
            return null;
        }

        return [
            'brand' => $method->brand,
            'last4' => $method->last4,
            'exp_month' => $method->exp_month,
            'exp_year' => $method->exp_year,
        ];
    }

    private function ownedTerm(ClientCompany $company, ClientPaymentTerm $term): ClientPaymentTerm
    {
        abort_unless($term->client_company_id === $company->id, 404);
        abort_unless($term->contract?->status === 'signed', 404);

        return $term;
    }

    /**
     * @return list<array{uuid: string, label: string, amount: string, due_on: string, automatic: bool, status: string, message: ?string, contract: string, project: string}>
     */
    private function terms(ClientCompany $company): array
    {
        return ClientPaymentTerm::query()
            ->where('client_company_id', $company->id)
            ->whereHas('contract', fn ($query) => $query->where('status', 'signed'))
            ->with(['contract:id,title,project_id', 'contract.project:id,name,project_number'])
            ->orderBy('due_on')
            ->orderBy('id')
            ->get()
            ->map(fn (ClientPaymentTerm $term): array => [
                'uuid' => $term->uuid,
                'label' => $term->label,
                'amount' => number_format((float) $term->amount, 2, '.', ''),
                'due_on' => $term->due_on?->format('M j, Y') ?? '',
                'automatic' => (bool) $term->automatic,
                'status' => $term->status,
                'message' => $term->message,
                'contract' => $term->contract?->title ?? 'Contract',
                'project' => trim(($term->contract?->project?->project_number ? $term->contract->project->project_number.' · ' : '').($term->contract?->project?->name ?? '')),
            ])
            ->all();
    }

    /**
     * @return list<array{uuid: string, amount: string, description: string, status: string, transaction_id: ?string, message: ?string, author: ?string, created_at: ?string}>
     */
    private function payments(ClientCompany $company): array
    {
        if (ClientPaymentViews::available()) {
            return DB::table('client_payment_listing')
                ->where('client_company_id', $company->id)
                ->orderByDesc('id')
                ->limit(30)
                ->get()
                ->map(fn (object $payment): array => [
                    'uuid' => $payment->uuid,
                    'amount' => number_format((float) $payment->amount, 2, '.', ''),
                    'description' => $payment->description,
                    'status' => $payment->status,
                    'transaction_id' => $payment->transaction_id,
                    'message' => $payment->message,
                    'author' => $payment->author_name,
                    'created_at' => $payment->created_at,
                ])
                ->all();
        }

        return ClientPayment::query()
            ->where('client_company_id', $company->id)
            ->with('user:id,name')
            ->latest()
            ->limit(30)
            ->get()
            ->map(fn (ClientPayment $payment): array => [
                'uuid' => $payment->uuid,
                'amount' => number_format((float) $payment->amount, 2, '.', ''),
                'description' => $payment->description,
                'status' => $payment->status,
                'transaction_id' => $payment->transaction_id,
                'message' => $payment->message,
                'author' => $payment->user?->name,
                'created_at' => $payment->created_at?->toDateTimeString(),
            ])
            ->all();
    }
}
