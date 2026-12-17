<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\Profession;
use App\Models\User;
use App\Services\TwoFactorAuthentication;
use App\Support\PhoneNumber;
use App\Support\UserViews;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('Profile/Edit', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => session('status'),
            'titles' => $this->titles(),
            'twoFactor' => $this->twoFactor($request->user(), app(TwoFactorAuthentication::class)),
            'passkeys' => $request->user()->webAuthnCredentials()->get()->map(fn ($credential) => [
                'id' => $credential->id,
                'alias' => $credential->alias ?? 'Passkey',
                'created_at' => $credential->created_at?->toDateString(),
            ])->values(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $user->fill([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'profile_title' => $validated['profile_title'] ?? null,
        ]);

        if ($request->hasFile('avatar')) {
            if ($user->avatar) {
                Storage::disk('public')->delete($user->avatar);
            }

            $user->avatar = $request->file('avatar')->store('avatars', 'public');
        }

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;

            if (app(TwoFactorAuthentication::class)->ready() && $user->two_factor_channel === 'email') {
                $user->two_factor_channel = $user->phone_verified_at ? 'sms' : null;
                $user->two_factor_enabled = $user->phone_verified_at !== null && (bool) $user->two_factor_enabled;
            }
        }

        $user->save();
        $this->rememberTitle($user->profile_title);

        return Redirect::route('profile.edit')->with('success', 'The information has been saved.');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        $user->forceDelete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function titles(): array
    {
        $names = collect(['Owner', 'Employee'])
            ->merge(User::query()->whereNotNull('profile_title')->where('profile_title', '!=', '')->pluck('profile_title'));

        $positions = UserViews::positions();

        if (is_array($positions)) {
            $names = $names->merge(collect($positions)->pluck('name'));
        } else {
            $names = $names->merge(Profession::query()->orderBy('name')->pluck('name'));
        }

        return $names
            ->map(fn (mixed $name): string => trim((string) $name))
            ->filter(fn (string $name): bool => $name !== '')
            ->unique(fn (string $name): string => mb_strtolower($name))
            ->sort(fn (string $left, string $right): int => strcasecmp($left, $right))
            ->values()
            ->map(fn (string $name, int $index): array => [
                'id' => $index + 1,
                'name' => $name,
            ])
            ->all();
    }

    private function rememberTitle(?string $title): void
    {
        $title = trim((string) $title);

        if ($title === '') {
            return;
        }

        $title = mb_substr($title, 0, 80);
        $exists = Profession::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($title)])
            ->exists();

        if (! $exists) {
            Profession::create(['name' => $title]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function twoFactor(User $user, TwoFactorAuthentication $twoFactor): array
    {
        if (! $twoFactor->ready()) {
            return [
                'enabled' => false,
                'channel' => null,
                'phoneMasked' => null,
                'emailMasked' => null,
                'emailAvailable' => false,
                'phoneVerified' => false,
                'required' => false,
            ];
        }

        $channels = $twoFactor->channels($user);

        return [
            'enabled' => (bool) $user->two_factor_enabled,
            'channel' => $user->two_factor_channel,
            'phoneMasked' => $user->phone_verified_at ? PhoneNumber::mask($user->two_factor_phone) : null,
            'emailMasked' => $user->email_verified_at ? PhoneNumber::maskEmail($user->email) : null,
            'emailAvailable' => collect($channels)->contains('id', 'email'),
            'phoneVerified' => $user->phone_verified_at !== null,
            'required' => $twoFactor->enrollmentRequired($user),
        ];
    }
}
