<?php

namespace App\Http\Controllers;

use App\Exceptions\TwoFactorDeliveryException;
use App\Services\TwoFactorAuthentication;
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class TwoFactorSettingsController extends Controller
{
    public function sendPhone(Request $request, TwoFactorAuthentication $twoFactor): RedirectResponse
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:32'],
            'sms_consent' => ['accepted'],
        ], [
            'sms_consent.accepted' => 'Check the box to agree to one-time sign-in codes by text before a code is sent.',
        ]);

        try {
            $twoFactor->requestPhoneCode($request->user(), $validated['phone']);
        } catch (TwoFactorDeliveryException $exception) {
            throw ValidationException::withMessages([
                'phone' => $exception->getMessage(),
            ]);
        }

        return back()->with('status', 'Gateway Door Systems LLC sent a one-time sign-in code to '.PhoneNumber::mask(PhoneNumber::e164($validated['phone'])).'. Reply STOP to opt out or HELP for help. Message and data rates may apply.');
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
