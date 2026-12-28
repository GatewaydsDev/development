<?php

namespace App\Http\Controllers\Admin;

use App\Events\ExpenseChanged;
use App\Exceptions\AiDraftException;
use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\Expense;
use App\Models\ExpensePayment;
use App\Models\Project;
use App\Models\User;
use App\Services\ReceiptScanService;
use App\Services\UserActivityLogger;
use App\Support\ExpenseReceiptFile;
use App\Support\ExpenseShareMail;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExpenseController extends Controller
{
    public function __construct(private ExpenseReceiptFile $receipts) {}

    public function index(Request $request): Response
    {
        $this->authorizeExpenses($request);

        $filters = $this->filterState($request);
        $search = $filters['search'];
        $category = $filters['category'];
        $group = $filters['group'];
        $status = $filters['status'];
        $allocation = $filters['allocation'];
        $from = $filters['from'];
        $to = $filters['to'];
        $filtered = $this->filteredExpenses($filters);

        $total = (string) $filtered->clone()->sum('amount');
        $expenseIds = $filtered->clone()->pluck('id');
        $paid = (string) ExpensePayment::query()
            ->whereIn('expense_id', $expenseIds)
            ->where('status', 'paid')
            ->sum('amount');
        $scheduled = (string) ExpensePayment::query()
            ->whereIn('expense_id', $expenseIds)
            ->where('status', 'scheduled')
            ->sum('amount');
        $outstanding = max(0, (float) $total - (float) $paid);
        $count = $filtered->clone()->count();

        return Inertia::render('Admin/Expenses/Index', [
            'filters' => [
                'search' => $search,
                'category' => $category,
                'group' => $group,
                'status' => $status,
                'allocation' => $allocation,
                'from' => $from,
                'to' => $to,
            ],
            'categories' => $this->categoryLabels(),
            'groups' => $this->groupSummaries($filtered),
            'allocations' => $this->allocationOptions(),
            'summary' => [
                'recorded' => number_format((float) $total, 2, '.', ''),
                'count' => $count,
                'paid' => number_format((float) $paid, 2, '.', ''),
                'outstanding' => number_format($outstanding, 2, '.', ''),
                'recurring_monthly' => $this->recurringMonthly($filtered),
            ],
            'total' => number_format((float) $total, 2, '.', ''),
            'paid' => number_format((float) $paid, 2, '.', ''),
            'scheduled' => number_format((float) $scheduled, 2, '.', ''),
            'count' => $count,
            'editor' => $this->formOptions(),
            'expenses' => $filtered
                ->with(['recorder:id,name', 'payments'])
                ->orderByRaw('case when group_name is null or group_name = ? then 1 else 0 end', [''])
                ->orderBy('group_name')
                ->orderByDesc('spent_on')
                ->orderByDesc('id')
                ->paginate(15)
                ->withQueryString()
                ->through(fn (Expense $expense): array => $this->payload($expense)),
        ]);
    }

    public function scan(Request $request, ReceiptScanService $scanner): JsonResponse
    {
        $this->authorizeExpenses($request);
        $request->validate(['receipt' => ['required', 'file', 'mimes:jpeg,jpg,png,webp,gif', 'mimetypes:image/jpeg,image/png,image/webp,image/gif', 'max:5120']]);

        try {
            return response()->json(['fields' => $scanner->scan($request->file('receipt'))]);
        } catch (AiDraftException $exception) {
            return response()->json(['message' => $exception->getMessage()], $exception->status);
        }
    }

    public function create(Request $request): Response
    {
        $this->authorizeExpenses($request);

        return Inertia::render('Admin/Expenses/Create', $this->formOptions());
    }

    public function edit(Request $request, Expense $expense): Response
    {
        $this->authorizeExpenses($request);
        $expense->load(['recorder:id,name', 'payments']);

        return Inertia::render('Admin/Expenses/Edit', [
            ...$this->formOptions(),
            'expense' => $this->payload($expense),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->authorizeExpenses($request);
        $validated = $this->validated($request);

        $expense = DB::transaction(function () use ($user, $validated): Expense {
            $attributes = $validated['expense'];
            $year = (int) substr((string) $attributes['spent_on'], 0, 4);
            $attributes['expense_number'] = Expense::nextNumber($year > 0 ? $year : (int) now()->year);
            $created = Expense::query()->create([
                ...$attributes,
                'user_id' => $user->id,
            ]);
            $this->syncPayments($created, $validated['payments']);
            $created->syncLedgerState();

            return $created;
        });
        $this->storeReceipt($expense, $request->file('receipt'));
        $this->publishExpense('saved', $expense);

        return redirect()
            ->route('admin.expenses.index')
            ->with('success', 'The expense was saved.');
    }

    public function update(Request $request, Expense $expense): RedirectResponse
    {
        $this->authorizeExpenses($request);
        $validated = $this->validated($request);

        $expense->fill($validated['expense']);

        if ($request->boolean('remove_receipt') && ! $request->hasFile('receipt')) {
            $this->deleteReceipt($expense);
            $expense->receipt_path = null;
            $expense->receipt_name = null;
        }

        $expense->save();
        $this->syncPayments($expense, $validated['payments']);
        $expense->syncLedgerState();
        $this->storeReceipt($expense, $request->file('receipt'));
        $this->publishExpense('saved', $expense);

        return redirect()
            ->route('admin.expenses.index')
            ->with('success', 'The expense was updated.');
    }

    public function markPaid(Request $request, Expense $expense): RedirectResponse
    {
        $this->authorizeExpenses($request);

        DB::transaction(function () use ($expense): void {
            $expense->load('payments');
            $paid = (float) $expense->payments->where('status', 'paid')->sum('amount');
            $remaining = round((float) $expense->amount - $paid, 2);

            if ($remaining > 0) {
                $expense->payments()->create([
                    'due_on' => now()->toDateString(),
                    'paid_on' => now()->toDateString(),
                    'amount' => number_format($remaining, 2, '.', ''),
                    'status' => 'paid',
                    'method' => $this->paymentMethodKey((string) ($expense->payment_method ?: 'Corporate Card')),
                ]);
            } else {
                $expense->payments()->where('status', 'scheduled')->update([
                    'status' => 'paid',
                    'paid_on' => now()->toDateString(),
                ]);
            }

            $expense->syncLedgerState();
        });

        return redirect()
            ->route('admin.expenses.index')
            ->with('success', 'The expense was marked paid.');
    }

    public function export(Request $request): StreamedResponse|\Illuminate\Http\Response
    {
        $this->authorizeExpenses($request);
        $filters = $this->filterState($request);
        $rows = $this->filteredExpenses($filters)
            ->with('payments')
            ->orderByDesc('spent_on')
            ->orderByDesc('id')
            ->limit(2000)
            ->get()
            ->map(fn (Expense $expense): array => $this->payload($expense));
        $format = $request->query('format') === 'pdf' ? 'pdf' : 'csv';
        $filename = 'expenses-'.now()->toDateString();

        if ($format === 'pdf') {
            return Pdf::loadView('expenses.ledger', [
                'rows' => $rows,
                'filters' => $filters,
            ])->setPaper('letter', 'landscape')->download($filename.'.pdf');
        }

        return response()->streamDownload(function () use ($rows): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Expense number', 'Date', 'Vendor', 'Memo', 'Allocation', 'Category', 'Method', 'Approval', 'Payment status', 'Total', 'Paid', 'Balance', 'Recurring']);

            foreach ($rows as $row) {
                fputcsv($handle, [
                    $row['expense_number'],
                    $row['expense_date'],
                    $row['vendor_name'],
                    $row['description'],
                    $row['department_or_project'],
                    $row['category_label'],
                    $row['payment_method'],
                    $row['approval_status'],
                    $row['payment_status'],
                    $row['amount'],
                    $row['paid_amount'],
                    $row['balance'],
                    $row['is_recurring'] ? 'Yes' : 'No',
                ]);
            }

            fclose($handle);
        }, $filename.'.csv', ['Content-Type' => 'text/csv']);
    }

    public function destroy(Request $request, Expense $expense): RedirectResponse
    {
        $this->authorizeExpenses($request);
        $this->publishExpense('removed', $expense);
        $this->deleteReceipt($expense);
        $expense->delete();

        return redirect()
            ->route('admin.expenses.index')
            ->with('success', 'The expense was removed.');
    }

    public function receipt(Request $request, Expense $expense): BinaryFileResponse
    {
        $this->authorizeExpenses($request);
        $this->receipts->normalize($expense);
        $expense->refresh();

        if ($request->boolean('preview')) {
            $preview = $this->receipts->previewPath($expense);
            abort_unless(is_string($preview), 404);
            app(UserActivityLogger::class)->logFileAccess($request->user(), $request, 'preview', $expense);

            return $this->inlineFile($preview, 'image/jpeg', 'receipt.jpg');
        }

        $path = $expense->receipt_path;

        abort_unless(
            is_string($path) && $path !== '' && Storage::disk('local')->exists($path),
            404,
        );

        $name = $this->safeFilename($expense->receipt_name ?: basename($path));
        $type = str_ends_with(strtolower($name), '.pdf') ? 'application/pdf' : 'image/jpeg';
        app(UserActivityLogger::class)->logFileAccess($request->user(), $request, 'download', $expense);

        return $this->inlineFile($path, $type, $name);
    }

    public function shareGroup(Request $request): JsonResponse
    {
        $this->authorizeExpenses($request);
        $group = trim((string) $request->query('group', ''));

        if (strlen($group) > 160) {
            $group = '';
        }

        $expenses = Expense::query()
            ->with('payments')
            ->when(
                $group === '',
                fn (Builder $query) => $query->where(fn (Builder $inner) => $inner
                    ->whereNull('group_name')
                    ->orWhere('group_name', '')),
                fn (Builder $query) => $query->where('group_name', $group),
            )
            ->orderByDesc('spent_on')
            ->orderByDesc('id')
            ->limit(51)
            ->get();
        $truncated = $expenses->count() > 50;
        $expenses = $expenses->take(50);

        $contacts = Contact::query()
            ->where('is_active', true)
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->orderBy('name')
            ->limit(200)
            ->get(['id', 'name', 'email', 'company'])
            ->filter(fn (Contact $contact): bool => filter_var($contact->email, FILTER_VALIDATE_EMAIL) !== false)
            ->map(fn (Contact $contact): array => [
                'id' => $contact->id,
                'name' => $contact->name,
                'email' => $contact->email,
                'company' => $contact->company ?: '',
            ])
            ->values();

        return response()->json([
            'group' => $group,
            'truncated' => $truncated,
            'expenses' => $expenses->map(fn (Expense $expense): array => [
                'id' => $expense->id,
                'spent_on' => $expense->spent_on?->toDateString(),
                'person_name' => $expense->person_name ?: '',
                'payee' => $expense->payee,
                'description' => $expense->description,
                'category_label' => Expense::CATEGORIES[$expense->category] ?? $expense->category,
                'amount' => $expense->amount,
                'notes' => $expense->notes ?: '',
                'payment_count' => $expense->payments->count(),
                'receipt_name' => $expense->receipt_name,
                'has_receipt' => is_string($expense->receipt_path) && $expense->receipt_path !== '',
            ])->values(),
            'contacts' => $contacts,
        ]);
    }

    public function share(Request $request, ExpenseShareMail $mail): RedirectResponse
    {
        $user = $this->authorizeExpenses($request);
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'message' => ['nullable', 'string', 'max:2000'],
            'group' => ['nullable', 'string', 'max:160'],
            'expenses' => ['required', 'array', 'min:1', 'max:50'],
            'expenses.*' => ['integer', 'distinct'],
            'receipts' => ['nullable', 'array', 'max:50'],
            'receipts.*' => ['integer', 'distinct'],
        ]);

        $mail->send(
            $user,
            array_map('intval', $validated['expenses']),
            array_map('intval', $validated['receipts'] ?? []),
            $validated['email'],
            $validated['message'] ?? null,
            $validated['group'] ?? null,
        );

        return back()->with('success', 'The expense details were emailed.');
    }

    private function authorizeExpenses(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->hasPermission('manage-expenses'), 403);

        return $user;
    }

    /**
     * @return array{expense: array{spent_on: string, person_name: string, payee: string, description: string, category: string, group_name: ?string, amount: string, notes: ?string}, payments: list<array{id: ?int, due_on: string, paid_on: ?string, amount: string, status: string, method: string}>}
     */
    private function validated(Request $request): array
    {
        $request->merge([
            'spent_on' => $request->filled('spent_on') ? $request->input('spent_on') : $request->input('expense_date'),
            'payee' => $request->filled('payee') ? $request->input('payee') : $request->input('vendor_name'),
            'project_id' => $request->input('project_id') === '' ? null : $request->input('project_id'),
            'due_date' => $request->input('due_date') === '' ? null : $request->input('due_date'),
            'department_or_project' => $request->input('department_or_project') === '' ? null : $request->input('department_or_project'),
        ]);

        $validated = $request->validate([
            'spent_on' => ['required', 'date'],
            'expense_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date'],
            'person_name' => ['required', 'string', 'max:160'],
            'payee' => ['required', 'string', 'max:160'],
            'vendor_name' => ['nullable', 'string', 'max:160'],
            'description' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', 'max:80'],
            'group_name' => ['nullable', 'string', 'max:160'],
            'department_or_project' => ['nullable', 'string', 'max:160'],
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'payment_method' => ['nullable', Rule::in(Expense::PAYMENT_METHODS)],
            'approval_status' => ['nullable', Rule::in(Expense::APPROVAL_STATUSES)],
            'is_recurring' => ['sometimes', 'boolean'],
            'billing_cycle' => ['nullable', Rule::in(array_keys(Expense::FREQUENCIES))],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:99999999.99'],
            'tax_amount' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'address' => ['nullable', 'string', 'max:255'],
            'recurring_frequency' => ['nullable', Rule::in(array_keys(Expense::FREQUENCIES))],
            'recurring_starts_on' => ['nullable', 'required_with:recurring_frequency', 'date'],
            'recurring_ends_on' => ['nullable', 'date', 'after_or_equal:recurring_starts_on'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'receipt' => ['nullable', 'file', 'mimes:pdf,jpeg,jpg,png,webp,gif', 'mimetypes:application/pdf,image/jpeg,image/png,image/webp,image/gif', 'max:5120'],
            'receipt_warning_confirmed' => ['sometimes', 'boolean'],
            'remove_receipt' => ['sometimes', 'boolean'],
            'payments' => ['nullable', 'array', 'max:60'],
            'payments.*.id' => ['nullable', 'integer'],
            'payments.*.due_on' => ['required', 'date'],
            'payments.*.paid_on' => ['nullable', 'date'],
            'payments.*.amount' => ['required', 'numeric', 'min:0.01', 'max:99999999.99'],
            'payments.*.status' => ['required', Rule::in(array_keys(ExpensePayment::STATUSES))],
            'payments.*.method' => ['required', Rule::in(array_keys(ExpensePayment::METHODS))],
        ]);

        $this->rejectPlaceholders($validated);
        $this->requireReceiptWarning($request, $validated);

        if ($request->boolean('is_recurring') && ! filled($validated['recurring_frequency'] ?? null)) {
            $validated['recurring_frequency'] = $validated['billing_cycle'] ?? 'monthly';
            $validated['recurring_starts_on'] = $validated['recurring_starts_on'] ?? $validated['spent_on'];
        }

        $recurring = filled($validated['recurring_frequency'] ?? null);
        $notes = trim((string) ($validated['notes'] ?? ''));
        $groupName = trim((string) ($validated['group_name'] ?? ''));
        $payments = [];

        foreach ($validated['payments'] ?? [] as $payment) {
            $status = $payment['status'];
            $paidOn = trim((string) ($payment['paid_on'] ?? ''));

            $payments[] = [
                'id' => isset($payment['id']) ? (int) $payment['id'] : null,
                'due_on' => $payment['due_on'],
                'paid_on' => $status === 'paid' ? ($paidOn !== '' ? $paidOn : $payment['due_on']) : null,
                'amount' => number_format((float) $payment['amount'], 2, '.', ''),
                'status' => $status,
                'method' => $payment['method'],
            ];
        }

        $vendor = trim((string) ($validated['vendor_name'] ?? $validated['payee']));
        $payee = trim($validated['payee']) !== '' ? trim($validated['payee']) : $vendor;
        $projectId = filled($validated['project_id'] ?? null) ? (int) $validated['project_id'] : null;
        $allocation = trim((string) ($validated['department_or_project'] ?? ''));

        if ($projectId !== null && $allocation === '') {
            $allocation = (string) Project::query()->whereKey($projectId)->value('name');
        }

        $method = $validated['payment_method'] ?? $this->ledgerMethod($payments[0]['method'] ?? 'card');

        return [
            'expense' => [
                'spent_on' => $validated['spent_on'],
                'expense_date' => $validated['spent_on'],
                'due_date' => $validated['due_date'] ?? ($payments[0]['due_on'] ?? $validated['spent_on']),
                'person_name' => trim($validated['person_name']),
                'payee' => $payee,
                'vendor_name' => $vendor !== '' ? $vendor : $payee,
                'description' => trim($validated['description']),
                'category' => $this->categoryValue(trim($validated['category'])),
                'group_name' => $groupName === '' ? null : $groupName,
                'department_or_project' => $allocation === '' ? null : $allocation,
                'project_id' => $projectId,
                'payment_method' => $method,
                'approval_status' => $validated['approval_status'] ?? 'Submitted',
                'amount' => number_format((float) $validated['amount'], 2, '.', ''),
                'tax_amount' => filled($validated['tax_amount'] ?? null) ? number_format((float) $validated['tax_amount'], 2, '.', '') : null,
                'address' => filled($validated['address'] ?? null) ? trim($validated['address']) : null,
                'is_recurring' => $recurring,
                'billing_cycle' => $recurring ? $validated['recurring_frequency'] : null,
                'recurring_frequency' => $recurring ? $validated['recurring_frequency'] : null,
                'recurring_starts_on' => $recurring ? $validated['recurring_starts_on'] : null,
                'recurring_ends_on' => $recurring ? ($validated['recurring_ends_on'] ?? null) : null,
                'notes' => $notes === '' ? null : $notes,
            ],
            'payments' => $payments,
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function rejectPlaceholders(array $validated): void
    {
        $errors = [];

        foreach (['person_name', 'payee', 'vendor_name', 'description', 'group_name', 'department_or_project', 'notes', 'address'] as $field) {
            $value = $validated[$field] ?? null;

            if (! is_string($value) || trim($value) === '') {
                continue;
            }

            $lower = mb_strtolower(trim($value));

            if ($lower === 'null' || $lower === 'undefined' || str_contains($value, '{{') || str_contains($value, '}}')) {
                $errors[$field] = 'Enter a real value. Template placeholders are not allowed.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function requireReceiptWarning(Request $request, array $validated): void
    {
        if ((float) $validated['amount'] <= 25 || $request->hasFile('receipt') || $request->boolean('receipt_warning_confirmed')) {
            return;
        }

        $expense = $request->route('expense');
        $keepsReceipt = $expense instanceof Expense
            && filled($expense->receipt_path)
            && ! $request->boolean('remove_receipt');

        if ($keepsReceipt) {
            return;
        }

        throw ValidationException::withMessages([
            'receipt' => 'Attach a receipt for expenses over $25, or confirm that this one can be saved without a receipt.',
        ]);
    }

    /**
     * @param  list<array{id: ?int, due_on: string, paid_on: ?string, amount: string, status: string, method: string}>  $payments
     */
    private function syncPayments(Expense $expense, array $payments): void
    {
        $kept = [];

        foreach ($payments as $payment) {
            $attributes = [
                'due_on' => $payment['due_on'],
                'paid_on' => $payment['paid_on'],
                'amount' => $payment['amount'],
                'status' => $payment['status'],
                'method' => $payment['method'],
            ];
            $existing = $payment['id']
                ? $expense->payments()->whereKey($payment['id'])->first()
                : null;

            if ($existing instanceof ExpensePayment) {
                $existing->update($attributes);
                $kept[] = $existing->id;

                continue;
            }

            $kept[] = $expense->payments()->create($attributes)->id;
        }

        $expense->payments()
            ->when($kept !== [], fn ($query) => $query->whereNotIn('id', $kept))
            ->delete();
    }

    private function publishExpense(string $action, Expense $expense): void
    {
        $expenseId = $expense->id;
        $summary = trim(implode(' ', array_filter([
            $expense->group_name,
            $expense->description,
        ])));

        DB::afterCommit(function () use ($action, $expenseId, $summary): void {
            rescue(fn () => broadcast(new ExpenseChanged(
                $action,
                $expenseId,
                $summary !== '' ? $summary : 'Expense',
            ))->toOthers());
        });
    }

    private function storeReceipt(Expense $expense, ?UploadedFile $file): void
    {
        if (! $file instanceof UploadedFile) {
            return;
        }

        $this->receipts->store($expense, $file);
    }

    private function deleteReceipt(Expense $expense): void
    {
        $this->receipts->delete($expense);
    }

    private function inlineFile(string $path, string $type, string $name): BinaryFileResponse
    {
        return response()->file(Storage::disk('local')->path($path), [
            'Content-Type' => $type,
            'Content-Disposition' => 'inline; filename="'.$this->safeFilename($name).'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function safeFilename(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[^A-Za-z0-9._ -]+/', '-', $name) ?: 'receipt';

        return $name;
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'categoryChoices' => $this->categoryChoices(),
            'groups' => $this->namedOptions('group_name'),
            'payees' => $this->namedOptions('payee'),
            'paymentStatuses' => ExpensePayment::STATUSES,
            'paymentMethods' => ExpensePayment::METHODS,
            'people' => $this->people(),
            'projects' => Project::query()
                ->orderBy('name')
                ->limit(300)
                ->get(['id', 'name', 'project_number'])
                ->map(fn (Project $project): array => [
                    'id' => $project->id,
                    'name' => $project->name,
                    'project_number' => $project->project_number,
                ])
                ->all(),
            'approvalStatuses' => Expense::APPROVAL_STATUSES,
            'ledgerMethods' => Expense::PAYMENT_METHODS,
            'allocationChoices' => Expense::ALLOCATIONS,
        ];
    }

    /**
     * @return array{search: string, category: string, group: string, status: string, allocation: string, from: string, to: string}
     */
    private function filterState(Request $request): array
    {
        $category = trim((string) $request->query('category', ''));
        $group = trim((string) $request->query('group', ''));
        $status = trim((string) $request->query('status', 'all'));

        return [
            'search' => trim((string) $request->query('search', '')),
            'category' => strlen($category) > 80 ? '' : $category,
            'group' => strlen($group) > 160 ? '' : $group,
            'status' => in_array($status, ['all', 'unpaid', 'paid', 'recurring'], true) ? $status : 'all',
            'allocation' => trim((string) $request->query('allocation', '')),
            'from' => $this->queryDate($request->query('from')),
            'to' => $this->queryDate($request->query('to')),
        ];
    }

    private function queryDate(mixed $value): string
    {
        $value = trim((string) $value);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : '';
    }

    /**
     * @param  array{search: string, category: string, group: string, status: string, allocation: string, from: string, to: string}  $filters
     * @return Builder<Expense>
     */
    private function filteredExpenses(array $filters): Builder
    {
        return Expense::query()
            ->when($filters['category'] !== '', fn (Builder $query) => $query->where('category', $filters['category']))
            ->when($filters['group'] !== '', fn (Builder $query) => $query->where('group_name', $filters['group']))
            ->when($filters['status'] === 'unpaid', fn (Builder $query) => $query->whereIn('payment_status', ['Unpaid', 'Scheduled']))
            ->when($filters['status'] === 'paid', fn (Builder $query) => $query->where('payment_status', 'Paid'))
            ->when($filters['status'] === 'recurring', fn (Builder $query) => $query->where(function (Builder $query): void {
                $query->where('is_recurring', true)->orWhereNotNull('recurring_frequency');
            }))
            ->when($filters['allocation'] !== '', fn (Builder $query) => $query->where('department_or_project', $filters['allocation']))
            ->when($filters['from'] !== '', fn (Builder $query) => $query->whereDate('expense_date', '>=', $filters['from']))
            ->when($filters['to'] !== '', fn (Builder $query) => $query->whereDate('expense_date', '<=', $filters['to']))
            ->when($filters['search'] !== '', function (Builder $query) use ($filters): void {
                $search = $filters['search'];
                $query->where(function (Builder $query) use ($search): void {
                    $query
                        ->where('payee', 'like', "%{$search}%")
                        ->orWhere('vendor_name', 'like', "%{$search}%")
                        ->orWhere('expense_number', 'like', "%{$search}%")
                        ->orWhere('person_name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhere('group_name', 'like', "%{$search}%")
                        ->orWhere('department_or_project', 'like', "%{$search}%")
                        ->orWhere('notes', 'like', "%{$search}%");
                });
            });
    }

    /**
     * @param  Builder<Expense>  $filtered
     */
    private function recurringMonthly(Builder $filtered): string
    {
        $total = 0.0;

        $filtered->clone()
            ->where(function (Builder $query): void {
                $query->where('is_recurring', true)->orWhereNotNull('recurring_frequency');
            })
            ->orderBy('id')
            ->each(function (Expense $expense) use (&$total): void {
                $total += $expense->monthlyCommitment();
            });

        return number_format($total, 2, '.', '');
    }

    /**
     * @return list<string>
     */
    private function allocationOptions(): array
    {
        $saved = Expense::query()
            ->whereNotNull('department_or_project')
            ->where('department_or_project', '!=', '')
            ->distinct()
            ->orderBy('department_or_project')
            ->pluck('department_or_project')
            ->all();

        return array_values(array_unique([...Expense::ALLOCATIONS, ...$saved]));
    }

    private function ledgerMethod(string $method): string
    {
        return match ($method) {
            'transfer' => 'ACH',
            'check' => 'Check',
            'cash' => 'Cash',
            'other' => 'Reimbursement',
            'card' => 'Corporate Card',
            default => in_array($method, Expense::PAYMENT_METHODS, true) ? $method : 'Corporate Card',
        };
    }

    private function paymentMethodKey(string $method): string
    {
        return match ($method) {
            'ACH' => 'transfer',
            'Check' => 'check',
            'Cash' => 'cash',
            'Reimbursement' => 'other',
            default => 'card',
        };
    }

    /**
     * @param  Builder<Expense>  $filtered
     * @return list<array{name: string, count: int, total: string}>
     */
    private function groupSummaries($filtered): array
    {
        return $filtered->clone()
            ->reorder()
            ->select('group_name')
            ->selectRaw('COUNT(*) as expense_count, SUM(amount) as total')
            ->groupBy('group_name')
            ->orderBy('group_name')
            ->get()
            ->map(fn (Expense $row): array => [
                'name' => (string) ($row->group_name ?? ''),
                'count' => (int) $row->expense_count,
                'total' => number_format((float) $row->total, 2, '.', ''),
            ])
            ->sortBy(fn (array $group): string => $group['name'] === '' ? '1' : '0'.$group['name'])
            ->values()
            ->all();
    }

    /**
     * @return array<string, string>
     */
    private function categoryLabels(): array
    {
        $labels = Expense::CATEGORIES;

        Expense::query()
            ->whereNotNull('category')
            ->distinct()
            ->orderBy('category')
            ->pluck('category')
            ->each(function (string $category) use (&$labels): void {
                if ($category === '' || array_key_exists($category, $labels) || in_array($category, $labels, true)) {
                    return;
                }

                $labels[$category] = $category;
            });

        return $labels;
    }

    /**
     * @return list<array{id: int, name: string, slug: string}>
     */
    private function categoryChoices(): array
    {
        $options = [];
        $id = 1;

        foreach (Expense::CATEGORIES as $key => $label) {
            $options[] = ['id' => $id, 'name' => $label, 'slug' => $key];
            $id++;
        }

        $known = [];

        foreach (Expense::CATEGORIES as $key => $label) {
            $known[] = mb_strtolower($key);
            $known[] = mb_strtolower($label);
        }

        Expense::query()
            ->whereNotNull('category')
            ->distinct()
            ->orderBy('category')
            ->pluck('category')
            ->each(function (string $category) use (&$options, $known): void {
                if ($category === '' || in_array(mb_strtolower($category), $known, true)) {
                    return;
                }

                $options[] = [
                    'id' => -1 * (abs(crc32('category|'.$category)) % 1000000000 + 1),
                    'name' => $category,
                    'slug' => $category,
                ];
            });

        return $options;
    }

    private function categoryValue(string $value): string
    {
        if (array_key_exists($value, Expense::CATEGORIES)) {
            return $value;
        }

        foreach (Expense::CATEGORIES as $key => $label) {
            if (mb_strtolower($label) === mb_strtolower($value)) {
                return $key;
            }
        }

        return $value;
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function namedOptions(string $column): array
    {
        return Expense::query()
            ->whereNotNull($column)
            ->where($column, '!=', '')
            ->distinct()
            ->orderBy($column)
            ->pluck($column)
            ->map(fn (string $name): array => [
                'id' => -1 * (abs(crc32($column.'|'.$name)) % 1000000000 + 1),
                'name' => $name,
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function people(): array
    {
        $users = User::query()->visibleTo(auth()->user())->orderBy('name')->get(['id', 'name']);
        $known = $users
            ->map(fn (User $user): string => mb_strtolower(trim($user->name)))
            ->all();
        $options = $users
            ->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name])
            ->all();

        Expense::query()
            ->whereNotNull('person_name')
            ->distinct()
            ->orderBy('person_name')
            ->pluck('person_name')
            ->each(function (string $name) use (&$options, $known): void {
                if (in_array(mb_strtolower(trim($name)), $known, true)) {
                    return;
                }

                $options[] = [
                    'id' => -1 * (abs(crc32($name)) % 1000000000 + 1),
                    'name' => $name,
                ];
            });

        return $options;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Expense $expense): array
    {
        $this->receipts->normalize($expense);
        $preview = $this->receipts->previewPath($expense);

        return [
            'id' => $expense->id,
            'spent_on' => $expense->spent_on?->toDateString(),
            'person_name' => $expense->person_name ?: ($expense->recorder?->name ?? ''),
            'payee' => $expense->payee,
            'description' => $expense->description,
            'category' => $expense->category,
            'category_label' => Expense::CATEGORIES[$expense->category] ?? $expense->category,
            'group_name' => $expense->group_name ?: '',
            'amount' => $expense->amount,
            'tax_amount' => $expense->tax_amount ?? '',
            'address' => $expense->address ?: '',
            'recurring_frequency' => $expense->recurring_frequency ?: '',
            'recurring_label' => $expense->recurring_frequency
                ? (Expense::FREQUENCIES[$expense->recurring_frequency] ?? $expense->recurring_frequency)
                : null,
            'recurring_starts_on' => $expense->recurring_starts_on?->toDateString(),
            'recurring_ends_on' => $expense->recurring_ends_on?->toDateString(),
            'next_charge_on' => $expense->nextChargeOn()?->toDateString(),
            'notes' => $expense->notes,
            'receipt_name' => $expense->receipt_name,
            'receipt_is_image' => $preview !== null,
            'receipt_url' => $expense->receipt_path
                ? route('admin.expenses.receipt', $expense, false)
                : null,
            'receipt_preview_url' => $preview !== null
                ? route('admin.expenses.receipt', ['expense' => $expense, 'preview' => 1], false)
                : null,
            'recorded_by' => $expense->recorder?->name,
            'paid_amount' => number_format((float) $expense->payments->where('status', 'paid')->sum('amount'), 2, '.', ''),
            'scheduled_amount' => number_format((float) $expense->payments->where('status', 'scheduled')->sum('amount'), 2, '.', ''),
            'balance' => number_format(max(0, (float) $expense->amount - (float) $expense->payments->where('status', 'paid')->sum('amount')), 2, '.', ''),
            'expense_number' => $expense->expense_number,
            'expense_date' => $expense->expense_date?->toDateString() ?: $expense->spent_on?->toDateString(),
            'due_date' => $expense->due_date?->toDateString(),
            'vendor_name' => $expense->vendor_name ?: $expense->payee,
            'payment_method' => $expense->payment_method ?: 'Corporate Card',
            'department_or_project' => $expense->department_or_project ?: '',
            'project_id' => $expense->project_id,
            'approval_status' => $expense->approval_status ?: 'Submitted',
            'payment_status' => $expense->payment_status ?: 'Unpaid',
            'is_recurring' => (bool) ($expense->is_recurring || $expense->recurring_frequency),
            'billing_cycle' => $expense->billing_cycle ?: ($expense->recurring_frequency ?: ''),
            'next_billing_date' => $expense->next_billing_date?->toDateString() ?: $expense->nextChargeOn()?->toDateString(),
            'payments' => $expense->payments->map(fn (ExpensePayment $payment): array => [
                'id' => $payment->id,
                'due_on' => $payment->due_on?->toDateString(),
                'paid_on' => $payment->paid_on?->toDateString(),
                'amount' => $payment->amount,
                'status' => $payment->status,
                'status_label' => ExpensePayment::STATUSES[$payment->status] ?? $payment->status,
                'method' => $payment->method,
                'method_label' => ExpensePayment::METHODS[$payment->method] ?? $payment->method,
            ])->values()->all(),
        ];
    }
}
