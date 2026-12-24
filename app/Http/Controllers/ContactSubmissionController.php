<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreContactSubmissionRequest;
use App\Jobs\SendContactFormSms;
use App\Mail\ContactSubmissionReceived;
use App\Models\Company;
use App\Models\ContactSubmission;
use App\Models\User;
use App\Notifications\NewContactSubmissionNotification;
use App\Services\MicrosoftGraphMailService;
use App\Support\ContactRobotCheck;
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class ContactSubmissionController extends Controller
{
    public function create(): Response
    {
        return $this->page();
    }

    public function registerRequest(): Response
    {
        return $this->page('Registration / Portal Access');
    }

    public function store(
        StoreContactSubmissionRequest $request,
        MicrosoftGraphMailService $mail,
    ): RedirectResponse {
        if ($request->filled('website')) {
            return back()->with([
                'contact.success' => true,
                'contact.status' => 'Your message has been sent to Gateway Door Systems.',
            ]);
        }

        $validated = $request->safe()->except([
            'website',
            'contact_guard',
            'inquiry_type',
            'challenge_token',
            'challenge_answer',
            'cf-turnstile-response',
        ]);
        $validated['source_url'] = $validated['source_url'] !== '' ? $validated['source_url'] : null;

        if ($request->filled('inquiry_type')) {
            $validated['project_type'] = $request->string('inquiry_type')->toString();
        }

        $submission = ContactSubmission::create([
            ...$validated,
            'ip_address' => $request->ip(),
            'user_agent' => str($request->userAgent())->limit(500, '')->toString(),
        ]);

        $recipient = $request->filled('inquiry_type')
            ? 'sales@gateway-ds.com'
            : $this->notificationRecipient();

        try {
            $this->deliverToSales($mail, $submission, $recipient);

            $submission->forceFill([
                'emailed_at' => now(),
            ])->save();
        } catch (Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages([
                'email' => 'There was an error sending your message. Please try again in a moment.',
            ]);
        }

        try {
            $this->notifyDashboardUsers($submission);
            $this->queueSmsNotification($submission);
        } catch (Throwable $exception) {
            report($exception);
        }

        ContactRobotCheck::consume($request);

        return back()->with([
            'contact.success' => true,
            'contact.status' => 'Your message has been sent to Gateway Door Systems.',
        ]);
    }

    private function page(?string $inquiryType = null): Response
    {
        return Inertia::render('Contact', [
            'canonicalUrl' => url()->current(),
            'inquiryType' => $inquiryType,
        ]);
    }

    private function deliverToSales(
        MicrosoftGraphMailService $mail,
        ContactSubmission $submission,
        string $recipient,
    ): void {
        $message = new ContactSubmissionReceived($submission);
        $sender = $this->salesMailboxUser($recipient);
        $graph = $sender instanceof User ? $mail->actingAs($sender) : $mail;

        $graph->send(
            $recipient,
            (string) $message->envelope()->subject,
            $message->render(),
            $submission->email,
        );
    }

    private function salesMailboxUser(string $recipient): ?User
    {
        return User::query()
            ->with('level')
            ->whereRaw('lower(microsoft_mailbox) = ?', [$recipient])
            ->get()
            ->first(function (User $user): bool {
                return $user->bypassesPermissionChecks()
                    && trim((string) $user->microsoft_client_secret) !== '';
            });
    }

    private function notificationRecipient(): string
    {
        foreach ([
            config('contact.recipient'),
            config('services.microsoft.mail_from'),
        ] as $address) {
            $sales = $this->mailbox($address);

            if ($sales !== null) {
                return $sales;
            }
        }

        $companyEmail = $this->mailbox(
            Company::query()
                ->where('is_active', true)
                ->latest()
                ->value('email')
        );

        if ($companyEmail !== null) {
            return $companyEmail;
        }

        return (string) config('mail.from.address');
    }

    private function mailbox(mixed $address): ?string
    {
        if (! is_string($address)) {
            return null;
        }

        $address = strtolower(trim($address));

        if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }

        return $address;
    }

    private function notifyDashboardUsers(ContactSubmission $submission): void
    {
        $recipient = strtolower(trim($this->notificationRecipient()));

        if ($recipient === '') {
            return;
        }

        $users = User::query()
            ->with('level')
            ->get()
            ->filter(function (User $user) use ($recipient): bool {
                return strtolower(trim((string) $user->microsoft_mailbox)) === $recipient
                    && $user->hasPermission('manage-notifications');
            });

        if ($users->isEmpty()) {
            return;
        }

        Notification::send($users, new NewContactSubmissionNotification($submission));
    }

    private function queueSmsNotification(ContactSubmission $submission): void
    {
        if (PhoneNumber::e164((string) config('services.twilio.to')) === null) {
            return;
        }

        SendContactFormSms::dispatch($submission);
    }
}
