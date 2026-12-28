<?php

namespace App\Support;

use App\Models\RegistrationRequest;
use App\Models\User;
use App\Services\MicrosoftGraphMailService;
use Illuminate\Support\Facades\URL;
use Throwable;

class RegistrationApproval
{
    public const ACCESS_MINUTES = 8;

    public const SENDER_MAILBOX = 'ricardo@gateway-ds.com';

    public static function levelOptions(): array
    {
        return collect(RegistrationAccess::ROLES)
            ->reject(fn (array $access): bool => $access['role'] === 'super_admin')
            ->map(fn (array $access): array => ['role' => $access['role'], 'label' => $access['level']])
            ->values()
            ->all();
    }

    public static function levelLabel(?string $role): string
    {
        foreach (RegistrationAccess::ROLES as $access) {
            if ($access['role'] === $role) {
                return $access['level'];
            }
        }

        return (string) $role;
    }

    /** Returns null when the email may request, otherwise a user-facing reason. */
    public function blockedReason(string $email): ?string
    {
        $existing = RegistrationRequest::where('email', $email)->latest('id')->first();

        if (! $existing || $existing->status === RegistrationRequest::COMPLETED) {
            return null;
        }

        if ($existing->status === RegistrationRequest::PENDING) {
            return 'A request for this email is already waiting for approval.';
        }

        if ($existing->isUsable()) {
            return 'This request was approved. An administrator creates the account.';
        }

        return 'The previous request for this email is closed. Contact the administrator to get a new one.';
    }

    public function request(string $name, string $email, ?string $ip): int
    {
        $registration = RegistrationRequest::create([
            'name' => $name,
            'email' => $email,
            'ip_address' => $ip,
        ]);

        $url = URL::temporarySignedRoute('register.review', now()->addDays(7), $registration);
        $html = $this->wrap(
            'New sign-up request',
            'Someone asked for access to Gateway. Review the request and choose their user level.',
            ['Name' => $name, 'Email' => $email, 'IP address' => (string) $ip],
            $url,
            'Review request',
            'Approving tells the person an administrator will create the account. Self-service sign-up is closed.',
        );

        $sent = $this->send($this->recipients(), 'Sign-up request: '.$email, $html);

        $this->send([$email], 'We received your Gateway sign-up request', $this->notice(
            'Request received',
            'Hi '.$name.', we received your request for access to Gateway. An administrator will review it, '
                .'and you will get an email with the result.',
        ));

        return $sent;
    }

    public function approve(RegistrationRequest $registration, string $role, User $approver): bool
    {
        $access = RegistrationAccess::assignment($this->codeForRole($role));

        $registration->update([
            'status' => RegistrationRequest::APPROVED,
            'role' => $access['role'],
            'level_id' => $access['level_id'],
            'token_hash' => null,
            'approved_by' => $approver->id,
            'approved_at' => now(),
            'expires_at' => null,
        ]);

        $html = $this->notice(
            'Your access request was approved',
            'Hi '.$registration->name.', your request was approved for '.self::levelLabel($access['role'])
                .'. Self-service sign-up is closed, so an administrator will create the account and send you the sign-in details.',
        );

        if ($this->send([$registration->email], 'Your Gateway access request was approved', $html) === 0) {
            $registration->update([
                'status' => RegistrationRequest::PENDING,
                'token_hash' => null,
                'expires_at' => null,
                'approved_at' => null,
                'approved_by' => null,
            ]);

            return false;
        }

        return true;
    }

    public function deny(RegistrationRequest $registration): void
    {
        $registration->update(['status' => RegistrationRequest::DENIED, 'token_hash' => null]);

        $this->send([$registration->email], 'Your Gateway sign-up request', $this->notice(
            'Request not approved',
            'Hi '.$registration->name.', your request for access to Gateway was not approved. '
                .'Contact the administrator if you think this is a mistake.',
        ));
    }

    public function reopen(RegistrationRequest $registration): void
    {
        if ($registration->status === RegistrationRequest::COMPLETED) {
            return;
        }

        $registration->update([
            'status' => RegistrationRequest::PENDING,
            'token_hash' => null,
            'expires_at' => null,
            'approved_at' => null,
            'approved_by' => null,
        ]);
    }

    public function findByToken(string $token): ?RegistrationRequest
    {
        return RegistrationRequest::where('token_hash', hash('sha256', $token))->first();
    }

    private function codeForRole(string $role): string
    {
        foreach (RegistrationAccess::ROLES as $digit => $access) {
            if ($access['role'] === $role) {
                return RegistrationAccess::PREFIX.$digit;
            }
        }

        return '';
    }

    /** @return list<string> */
    public function recipients(): array
    {
        $admins = User::query()->get()->filter(fn (User $user): bool => $user->isSuperAdmin());
        $ricardo = $admins->filter(fn (User $user): bool => str_starts_with(strtolower($user->name), 'ricardo'));

        return ($ricardo->isNotEmpty() ? $ricardo : $admins)
            ->map(fn (User $user): string => strtolower(trim(
                filter_var($user->microsoft_mailbox, FILTER_VALIDATE_EMAIL) !== false
                    ? $user->microsoft_mailbox
                    : (string) $user->email,
            )))
            ->filter(fn (string $email): bool => filter_var($email, FILTER_VALIDATE_EMAIL) !== false)
            ->unique()
            ->values()
            ->all();
    }

    /** @param list<string> $recipients */
    private function send(array $recipients, string $subject, string $html): int
    {
        $mail = app(MicrosoftGraphMailService::class);
        $sender = self::SENDER_MAILBOX;
        $sent = 0;

        foreach ($recipients as $email) {
            try {
                $mail->sendFromMailbox($sender, $email, $subject, $html, 'Ricardo Scarpim');
                $sent++;
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $sent;
    }

    private function notice(string $title, string $message): string
    {
        return '<div style="font-family:Arial,sans-serif;color:#111827;max-width:560px">'
            .'<h2 style="margin:0 0 12px">'.e($title).'</h2><p>'.e($message).'</p></div>';
    }

    /** @param array<string, string> $rows */
    private function wrap(string $title, string $intro, array $rows, string $url, string $button, string $note): string
    {
        $table = '';

        foreach ($rows as $label => $value) {
            $table .= '<tr><td style="padding:6px 12px 6px 0;color:#6b7280">'.e($label).'</td>'
                .'<td style="padding:6px 0;font-weight:600">'.e($value).'</td></tr>';
        }

        return '<div style="font-family:Arial,sans-serif;color:#111827;max-width:560px">'
            .'<h2 style="margin:0 0 12px">'.e($title).'</h2><p>'.e($intro).'</p>'
            .'<table style="border-collapse:collapse;margin:16px 0">'.$table.'</table>'
            .'<table role="presentation" cellpadding="0" cellspacing="0" style="margin:16px 0"><tr>'
            .'<td bgcolor="#3FCF8E" style="background:#3FCF8E;border-radius:6px;padding:12px 22px">'
            .'<a href="'.e($url).'" target="_blank" style="color:#111827;font-weight:600;font-size:15px;'
            .'text-decoration:none;display:inline-block">'.e($button).'</a></td></tr></table>'
            .'<p style="font-size:13px;color:#374151">Button not working? Click this link: '
            .'<a href="'.e($url).'" target="_blank" style="color:#047857;word-break:break-all">'.e($url).'</a></p>'
            .'<p style="color:#6b7280;font-size:12px">'.e($note).'</p></div>';
    }
}
