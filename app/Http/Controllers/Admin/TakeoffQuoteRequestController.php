<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\AuthorizesTakeoffs;
use App\Http\Controllers\Controller;
use App\Models\ContactDirectory\ContactDirectoryContact;
use App\Models\Takeoff;
use App\Models\TakeoffSupplierRequest;
use App\Services\ContactDirectory\ContactEmailService;
use App\Services\ContactDirectory\EmailTemplateRenderer;
use App\Support\TakeoffQuoteRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class TakeoffQuoteRequestController extends Controller
{
    use AuthorizesTakeoffs;

    public function show(Request $request, Takeoff $takeoff, ContactEmailService $emailService): JsonResponse
    {
        $user = $this->ensureEditable($request, $takeoff);
        abort_unless(Gate::forUser($user)->allows('view-contacts-directory'), 403);

        $draft = TakeoffQuoteRequest::draft($takeoff, $user);

        return response()->json([
            'subject' => $draft['subject'],
            'body' => $draft['body'],
            'can_send' => $emailService->canSend($user),
            'suppliers' => $this->suppliers(),
            'sent' => TakeoffSupplierRequest::query()
                ->with('contact:id,supplier_name,first_name,last_name')
                ->where('takeoff_id', $takeoff->id)
                ->where('mail_delivered', true)
                ->latest('id')
                ->limit(8)
                ->get()
                ->map(fn (TakeoffSupplierRequest $sent): array => [
                    'supplier' => $sent->contact?->supplierLabel() ?: 'Supplier',
                    'sent_on' => $sent->created_at?->format('m/d/Y'),
                ])
                ->all(),
        ]);
    }

    public function store(Request $request, Takeoff $takeoff, ContactEmailService $emailService, EmailTemplateRenderer $renderer): RedirectResponse
    {
        $user = $this->ensureEditable($request, $takeoff);
        abort_unless(Gate::forUser($user)->allows('view-contacts-directory'), 403);
        abort_unless($emailService->canSend($user), 403, 'Your account has no Microsoft 365 mailbox assigned.');

        $data = $request->validate([
            'contact_id' => ['required', 'integer', Rule::exists('contact_directory_contacts', 'id')->where('contact_type', 'supplier')],
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:60000'],
        ]);

        $openings = $takeoff->openings()
            ->whereNotIn('disposition', ['excluded', 'not_applicable'])
            ->exists();

        if (! $openings) {
            return back()->withErrors(['body' => 'Add an opening before requesting a quote.']);
        }

        $supplier = ContactDirectoryContact::query()->with('emailAddresses')->findOrFail($data['contact_id']);
        $email = $supplier->emailAddresses->firstWhere('is_primary', true)?->email_address
            ?: $supplier->emailAddresses->first()?->email_address;

        if (! filled($email)) {
            return back()->withErrors(['contact_id' => 'This supplier has no email address.']);
        }

        $body = $renderer->sanitize($data['body']);
        $activity = $emailService->sendAndRecord($user, $supplier, null, [$email], $data['subject'], $body);

        TakeoffSupplierRequest::query()->create([
            'takeoff_id' => $takeoff->id,
            'contact_id' => $supplier->id,
            'subject' => $data['subject'],
            'body' => $body,
            'recipients' => [$email],
            'sent_by' => $user->id,
            'mail_delivered' => $activity->mail_delivered,
        ]);

        if (! $activity->mail_delivered) {
            return back()->withErrors([
                'body' => 'The email provider did not accept the message. Nothing was sent.',
            ])->withInput();
        }

        $takeoff->record($user, 'quote_request.sent', 'Asked '.$supplier->supplierLabel().' to quote the openings.');

        return back()->with('success', 'Quote request sent to '.$supplier->supplierLabel().'.');
    }

    /**
     * @return list<array{id: int, name: string, email: string}>
     */
    private function suppliers(): array
    {
        return ContactDirectoryContact::query()
            ->with('emailAddresses')
            ->where('contact_type', 'supplier')
            ->where('is_active', true)
            ->whereHas('emailAddresses')
            ->orderBy('supplier_name')
            ->orderBy('first_name')
            ->limit(300)
            ->get()
            ->map(function (ContactDirectoryContact $supplier): array {
                $email = $supplier->emailAddresses->firstWhere('is_primary', true)?->email_address
                    ?: $supplier->emailAddresses->first()?->email_address;

                return [
                    'id' => $supplier->id,
                    'name' => $supplier->supplierLabel(),
                    'email' => (string) $email,
                ];
            })
            ->filter(fn (array $supplier): bool => $supplier['email'] !== '')
            ->values()
            ->all();
    }
}
