<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\LoginUnlockController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegistrationReviewController;
use App\Http\Controllers\Auth\TwoFactorLoginController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Controllers\WebAuthn\WebAuthnLoginController;
use Illuminate\Support\Facades\Route;

Route::middleware(['guest', 'prevent-back-history'])->group(function () {
    Route::post('webauthn/login/options', [WebAuthnLoginController::class, 'options'])
        ->middleware('throttle:20,1,webauthn-login-options')
        ->name('webauthn.login.options');
    Route::post('webauthn/login', [WebAuthnLoginController::class, 'login'])
        ->middleware('throttle:10,1,webauthn-login')
        ->name('webauthn.login');

    Route::get('login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::post('login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:5,1,login');

    Route::get('two-factor', [TwoFactorLoginController::class, 'create'])
        ->name('two-factor.login');
    Route::post('two-factor', [TwoFactorLoginController::class, 'store'])
        ->middleware('throttle:10,1,two-factor')
        ->name('two-factor.store');
    Route::post('two-factor/send', [TwoFactorLoginController::class, 'send'])
        ->middleware('throttle:6,1,two-factor-send')
        ->name('two-factor.send');

    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');

    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:5,1,password-email')
        ->name('password.email');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])
        ->middleware('throttle:20,1,password-reset')
        ->name('password.reset');

    Route::post('reset-password/code', [NewPasswordController::class, 'sendCode'])
        ->middleware('throttle:6,1,password-code')
        ->name('password.code');

    Route::post('reset-password', [NewPasswordController::class, 'store'])
        ->middleware('throttle:10,1,password-store')
        ->name('password.store');
});

Route::get('login-unlock/{user}/allow', [LoginUnlockController::class, 'quick'])
    ->middleware(['signed', 'throttle:20,1,login-unlock'])
    ->name('login.unlock.quick');

Route::middleware(['auth', 'prevent-back-history'])->group(function () {
    Route::get('login-unlock/{user}', [LoginUnlockController::class, 'show'])
        ->middleware(['signed', 'can:unlock-accounts'])
        ->name('login.unlock.show');

    Route::post('login-unlock/{user}', [LoginUnlockController::class, 'store'])
        ->middleware('can:unlock-accounts')
        ->name('login.unlock.store');

    Route::get('register-review/{registration}', [RegistrationReviewController::class, 'show'])
        ->middleware(['signed', 'can:review-registrations'])
        ->name('register.review');

    Route::post('register-review/{registration}/approve', [RegistrationReviewController::class, 'approve'])
        ->middleware('can:review-registrations')
        ->name('register.approve');

    Route::post('register-review/{registration}/deny', [RegistrationReviewController::class, 'deny'])
        ->middleware('can:review-registrations')
        ->name('register.deny');

    Route::post('register-review/{registration}/reopen', [RegistrationReviewController::class, 'reopen'])
        ->middleware('can:review-registrations')
        ->name('register.reopen');
});

Route::post('session/unlock', [AuthenticatedSessionController::class, 'unlock'])
    ->middleware(['auth', 'throttle:10,1,session-unlock'])
    ->name('session.unlock');

Route::middleware(['auth', 'prevent-back-history', 'can:manage-profile'])->group(function () {
    Route::get('verify-email', EmailVerificationPromptController::class)
        ->name('verification.notice');

    Route::get('verify-email/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:6,1,verification-verify'])
        ->name('verification.verify');

    Route::post('email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:6,1,verification-send')
        ->name('verification.send');

    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])
        ->name('password.confirm');

    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store']);

    Route::put('password', [PasswordController::class, 'update'])->name('password.update');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');
});
