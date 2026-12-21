<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MicrosoftAccount;
use App\Support\MicrosoftAccountCatalog;
use App\Support\MicrosoftConnectionTest;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class MicrosoftAccountController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorizeManager($request);

        $search = trim((string) $request->query('search', ''));
        $highlight = trim((string) $request->query('highlight', ''));

        return Inertia::render('Admin/MicrosoftAccounts/Index', [
            'filters' => [
                'search' => $search,
                'highlight' => $highlight !== '' ? $highlight : null,
            ],
            'accounts' => MicrosoftAccount::query()
                ->when($search !== '', function ($query) use ($search): void {
                    $query->where(function ($query) use ($search): void {
                        $query->where('username', 'like', "%{$search}%")
                            ->orWhere('mailbox', 'like', "%{$search}%");
                    });
                })
                ->when($highlight !== '', function ($query) use ($highlight): void {
                    $query->orderByRaw('CASE WHEN uuid = ? THEN 0 ELSE 1 END', [$highlight]);
                })
                ->orderBy('username')
                ->paginate(10)
                ->withQueryString()
                ->through(fn (MicrosoftAccount $account): array => $this->payload($account)),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorizeManager($request);

        return Inertia::render('Admin/MicrosoftAccounts/Create');
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeManager($request);

        $account = MicrosoftAccount::query()->create($this->validated($request));
        MicrosoftAccountCatalog::applyToUsers();

        return redirect()
            ->route('admin.microsoft-accounts.index', ['highlight' => $account->uuid])
            ->with('success', 'Microsoft 365 account created.');
    }

    public function edit(Request $request, MicrosoftAccount $microsoftAccount): Response
    {
        $this->authorizeManager($request);

        return Inertia::render('Admin/MicrosoftAccounts/Edit', [
            'account' => $this->payload($microsoftAccount, true),
        ]);
    }

    public function update(Request $request, MicrosoftAccount $microsoftAccount): RedirectResponse
    {
        $this->authorizeManager($request);

        $microsoftAccount->fill($this->validated($request, $microsoftAccount))->save();
        MicrosoftAccountCatalog::applyToUsers();

        return redirect()
            ->route('admin.microsoft-accounts.index', ['highlight' => $microsoftAccount->uuid])
            ->with('success', 'Microsoft 365 account updated.');
    }

    public function destroy(Request $request, MicrosoftAccount $microsoftAccount): RedirectResponse
    {
        $this->authorizeManager($request);

        $microsoftAccount->delete();

        return redirect()
            ->route('admin.microsoft-accounts.index')
            ->with('success', 'Microsoft 365 account deleted.');
    }

    public function test(Request $request, MicrosoftAccount $microsoftAccount): JsonResponse
    {
        $this->authorizeManager($request);

        $result = MicrosoftConnectionTest::inspect(
            trim((string) $microsoftAccount->tenant_id),
            trim((string) $microsoftAccount->client_id),
            trim((string) $microsoftAccount->client_secret),
            trim((string) ($microsoftAccount->mailbox ?: $microsoftAccount->username)),
            trim((string) $microsoftAccount->client_secret_id),
        );

        $microsoftAccount->forceFill([
            'last_tested_at' => now(),
            'last_test_ok' => $result['ok'],
            'last_test_message' => $result['message'],
            'graph_metadata' => $result['metadata'] !== []
                ? $result['metadata']
                : $microsoftAccount->graph_metadata,
        ])->save();

        return response()->json([
            'ok' => $result['ok'],
            'message' => $result['message'],
            'account' => $this->payload($microsoftAccount->fresh() ?? $microsoftAccount),
        ], $result['ok'] ? 200 : 422);
    }

    private function authorizeManager(Request $request): void
    {
        abort_unless($request->user()?->managesMicrosoft365(), 403);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?MicrosoftAccount $account = null): array
    {
        foreach (['username', 'mailbox', 'tenant_id', 'client_id', 'client_secret_id'] as $field) {
            if ($request->exists($field) && is_string($request->input($field))) {
                $request->merge([
                    $field => strtolower(trim($request->input($field))),
                ]);
            }
        }

        if ($request->exists('client_secret') && is_string($request->input('client_secret'))) {
            $request->merge([
                'client_secret' => trim($request->input('client_secret')),
            ]);
        }

        $validated = $request->validate([
            'username' => [
                'required',
                'string',
                'email:rfc',
                'max:255',
                Rule::unique('microsoft_accounts', 'username')->ignore($account?->id),
            ],
            'mailbox' => ['nullable', 'string', 'email:rfc', 'max:255'],
            'tenant_id' => ['nullable', 'uuid'],
            'client_id' => ['nullable', 'uuid'],
            'client_secret_id' => ['nullable', 'uuid'],
            'client_secret' => [
                'nullable',
                'string',
                'max:255',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || $value === '') {
                        return;
                    }

                    if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) === 1) {
                        $fail('Enter the Microsoft secret Value. The Secret ID belongs in its own field.');
                    }
                },
            ],
            'remove_client_secret' => ['sometimes', 'boolean'],
        ]);

        $payload = [
            'username' => $validated['username'],
            'mailbox' => ($validated['mailbox'] ?? '') !== '' ? $validated['mailbox'] : $validated['username'],
            'tenant_id' => ($validated['tenant_id'] ?? '') !== '' ? $validated['tenant_id'] : null,
            'client_id' => ($validated['client_id'] ?? '') !== '' ? $validated['client_id'] : null,
            'client_secret_id' => ($validated['client_secret_id'] ?? '') !== '' ? $validated['client_secret_id'] : null,
        ];

        $secret = $validated['client_secret'] ?? '';

        if (is_string($secret) && $secret !== '') {
            $payload['client_secret'] = $secret;
        } elseif ($request->boolean('remove_client_secret')) {
            $payload['client_secret'] = null;
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(MicrosoftAccount $account, bool $forEdit = false): array
    {
        $metadata = is_array($account->graph_metadata) ? $account->graph_metadata : [];

        return [
            'uuid' => $account->uuid,
            'username' => $account->username,
            'mailbox' => $account->mailbox,
            'tenant_id' => $account->tenant_id,
            'client_id' => $account->client_id,
            'client_secret_id' => $account->client_secret_id,
            'secret_saved' => filled($account->client_secret),
            'last_tested_at' => $account->last_tested_at?->toIso8601String(),
            'last_test_ok' => $account->last_test_ok,
            'last_test_message' => $account->last_test_message,
            'display_name' => $metadata['display_name'] ?? null,
            'job_title' => $metadata['job_title'] ?? null,
            'account_enabled' => $metadata['account_enabled'] ?? null,
            'account_status' => $metadata['account_status'] ?? 'unknown',
            'secret_expires_at' => $metadata['secret_expires_at'] ?? null,
            'secret_expiry_status' => $metadata['secret_expiry_status'] ?? (filled($account->client_secret) ? 'unknown' : 'missing'),
            'secret_days_remaining' => $metadata['secret_days_remaining'] ?? null,
            'permissions' => $metadata['permissions'] ?? [],
            'permission_granted' => $metadata['permission_granted'] ?? 0,
            'permission_required' => $metadata['permission_required'] ?? 3,
            'unread_count' => $metadata['unread_count'] ?? ['value' => null, 'status' => 'unavailable'],
            'mailbox_quota' => $metadata['mailbox_quota'] ?? ['value' => null, 'status' => 'unavailable'],
            'mailbox_used' => $metadata['mailbox_used'] ?? ['value' => null, 'status' => 'unavailable'],
            'mfa_status' => $metadata['mfa_status'] ?? ['value' => null, 'status' => 'unavailable'],
            'last_sign_in_at' => $metadata['last_sign_in_at'] ?? ['value' => null, 'status' => 'unavailable'],
            ...($forEdit ? ['client_secret' => ''] : []),
        ];
    }
}
