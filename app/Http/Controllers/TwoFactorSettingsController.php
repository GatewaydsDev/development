<?php

namespace App\Http\Controllers;

use App\Exceptions\TwoFactorDeliveryException;
use App\Services\Sms\SmsSender;
use App\Services\TwoFactorAuthentication;
use App\Support\PhoneNumber;
use App\Support\SmsSendTrace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class TwoFactorSettingsController extends Controller
{
    public function sendPhone(Request $request, TwoFactorAuthentication $twoFactor, SmsSendTrace $trace): RedirectResponse
    {
        $trace->reset();
        $trace->add('Send verification code was clicked.');

        try {
            $validated = $request->validate([
                'phone' => ['required', 'string', 'max:32'],
                'sms_consent' => ['accepted'],
            ], [
                'sms_consent.accepted' => 'Check the box to agree to one-time sign-in codes by text before a code is sent.',
            ]);
        } catch (ValidationException $exception) {
            $trace->add('The form is missing a mobile number or SMS consent, so Twilio was not contacted.');
            session()->flash('smsProcess', $trace->text());

            throw $exception;
        }

        $trace->add('SMS consent is checked.');

        try {
            $twoFactor->requestPhoneCode($request->user(), $validated['phone']);
        } catch (ValidationException $exception) {
            session()->flash('smsProcess', $trace->text());

            throw $exception;
        } catch (TwoFactorDeliveryException $exception) {
            session()->flash('smsProcess', $trace->text());
            Log::warning('Profile 2FA text delivery failed.', [
                'user_id' => $request->user()?->id,
                'sender' => app(SmsSender::class)::class,
                'has_sid' => trim((string) config('services.twilio.sid')) !== '',
                'has_token' => trim((string) config('services.twilio.token')) !== '',
                'has_from' => trim((string) config('services.twilio.from')) !== '',
                'has_messaging_service' => trim((string) config('services.twilio.messaging_service_sid')) !== '',
                'reason' => $exception->getMessage(),
            ]);

            throw ValidationException::withMessages([
                'phone' => $exception->getMessage(),
            ]);
        }

        return back()
            ->with('status', 'Gateway Door Systems LLC sent a one-time sign-in code to '.PhoneNumber::mask(PhoneNumber::e164($validated['phone'])).'. Reply STOP to opt out or HELP for help. Message and data rates may apply.')
            ->with('smsProcess', $trace->text());
    }

    public function confirmPhone(Request $request, TwoFactorAuthentication $twoFactor): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:12'],
        ]);

        $twoFactor->confirmPhone($request->user(), $validated['code']);

        return back()->with('success', 'The mobile number is verified.');
    }

    public function update(Request $request, TwoFactorAuthentication $twoFactor): RedirectResponse
    {
        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'channel' => ['nullable', 'in:sms,email'],
        ]);

        $twoFactor->save(
            $request->user(),
            $request->boolean('enabled'),
            $validated['channel'] ?? null,
        );

        return back()->with('success', $request->boolean('enabled')
            ? 'Sign-in codes are on.'
            : 'Sign-in codes are off.');
    }
}
