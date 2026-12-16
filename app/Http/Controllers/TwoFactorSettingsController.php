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
        ]);

        try {
            $twoFactor->requestPhoneCode($request->user(), $validated['phone']);
        } catch (TwoFactorDeliveryException $exception) {
            throw ValidationException::withMessages([
                'phone' => $exception->getMessage(),
            ]);
        }

        return back()->with('status', 'A verification code was sent to '.PhoneNumber::mask(PhoneNumber::e164($validated['phone'])).'.');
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
