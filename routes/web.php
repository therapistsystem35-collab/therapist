<?php

use App\Core\Auth\Http\Controllers\ResetPasswordController;
use App\Core\Auth\Middleware\BlockDuringMaintenance;
use App\Core\Auth\Middleware\RecordUserLastSeen;
use App\Core\Auth\Middleware\RejectExpiredTherapistSubscription;
use App\Core\Auth\Middleware\RejectSoftDeletedAuthenticatedUser;
use App\Http\Controllers\Auth\ActivateAccountController;
use App\Http\Controllers\Auth\PasswordRecoveryController;
use App\Http\Controllers\CspViolationReportController;
use App\Http\Controllers\NotFoundFallbackController;
use App\Http\Controllers\PublicSite\CsrfTokenController;
use App\Http\Controllers\PublicSite\TherapistPhotoController;
use App\Http\Controllers\Rum\WebVitalsBeaconController;
use App\Http\Controllers\Spa\SpaController;
use App\Http\Controllers\Webhooks\MetaWhatsAppWebhookController;
use App\Http\Controllers\Whish\WhishCallbackController;
use App\Http\Middleware\VerifyMetaWebhookSignature;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Http\Controllers\NewPasswordController;

/*
| Shared web routes. Each area owns its own file, loaded from
| bootstrap/app.php in the same `web` group: routes/site.php (marketing), routes/blog.php
| (blog), routes/booking.php (booking, appointment links, exercise share).
*/

Route::post('/csp-violation-report', CspViolationReportController::class)
    ->middleware('throttle:30,1')
    ->name('csp.violation-report');

Route::post('/rum/web-vitals', WebVitalsBeaconController::class)
    ->middleware('throttle:60,1')
    ->name('rum.web-vitals');

Route::middleware('web')->group(function (): void {
    Route::get('/csrf-token', CsrfTokenController::class)->name('csrf-token');

    Route::get('/whish/callback/success', [WhishCallbackController::class, 'success'])
        ->middleware('throttle:60,1')
        ->name('whish.callback.success');
    Route::get('/whish/callback/failure', [WhishCallbackController::class, 'failure'])
        ->middleware('throttle:60,1')
        ->name('whish.callback.failure');
    Route::get('/whish/redirect/success', [WhishCallbackController::class, 'redirectSuccess'])
        ->middleware('throttle:60,1')
        ->name('whish.redirect.success');
    Route::get('/whish/redirect/failure', [WhishCallbackController::class, 'redirectFailure'])
        ->middleware('throttle:60,1')
        ->name('whish.redirect.failure');
});

Route::middleware('web')->group(function (): void {
    Route::get('/activate/{token}', [ActivateAccountController::class, 'show'])
        ->where('token', '[A-Za-z0-9]+')
        ->name('activate.show');

    Route::post('/activate/{token}', [ActivateAccountController::class, 'store'])
        ->where('token', '[A-Za-z0-9]+')
        ->middleware('throttle:account-activation')
        ->name('activate.store');
});

Route::middleware(array_merge(config('fortify.middleware', ['web']), ['guest:web']))->group(function (): void {
    Route::get('/forgot-password', [PasswordRecoveryController::class, 'showForgotForm'])
        ->name('password'.'.'.'request');

    Route::post('/forgot-password', [PasswordRecoveryController::class, 'sendRecovery'])
        ->middleware('throttle:password-recovery')
        ->name('password'.'.'.'email');

    Route::get('/verify-reset-otp', [PasswordRecoveryController::class, 'showOtpForm'])
        ->name('password.otp.show');

    Route::post('/verify-reset-otp/resend', [PasswordRecoveryController::class, 'resendOtp'])
        ->middleware('throttle:password-recovery')
        ->name('password.otp.resend');

    Route::post('/verify-reset-otp', [PasswordRecoveryController::class, 'verifyOtp'])
        ->middleware('throttle:password-otp-verify')
        ->name('password.otp.verify');

    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password'.'.'.'reset');

    Route::post('/reset-password', [ResetPasswordController::class, 'store'])
        ->name('password'.'.'.'update');
});

// Dev-only showcase of the shared components (router.tsx registers it only in Vite dev).
if (app()->isLocal()) {
    Route::middleware(['web', 'auth'])
        ->get('/_components', SpaController::class)
        ->defaults('panel', 'physio')
        ->defaults('cutover', true)
        ->name('spa.components');

    Route::middleware('web')->group(__DIR__.'/dev.php');
}

// Meta WhatsApp Cloud API webhook: GET subscription check, POST statuses and inbound messages.
Route::middleware('throttle:meta-webhook')
    ->prefix('webhooks/meta/whatsapp')
    ->name('webhooks.meta-whatsapp.')
    ->group(function (): void {
        Route::get('/', [MetaWhatsAppWebhookController::class, 'verify'])->name('verify');
        Route::post('/', [MetaWhatsAppWebhookController::class, 'receive'])
            ->middleware(VerifyMetaWebhookSignature::class)
            ->name('receive');
    });

// Therapist profile photos (booking pages, panel avatar). Versioned URLs, cached for a year.
Route::get('/avatars/{therapist}/{size}.webp', [TherapistPhotoController::class, 'show'])
    ->whereNumber('therapist')
    ->where('size', '512|128')
    ->name('therapist-photo');

// A URL no route matches. GET and HEAD keep the web group so errors.404 can be role-aware (session
// and auth), minus the middleware that would turn the 404 into a redirect or write last_seen_at and
// activity rows. A trashed or inactive user gets the guest version anyway. (Without this, an unmatched
// URL ran no web middleware at all, so the page could never know the user.)
Route::fallback(NotFoundFallbackController::class)
    ->withoutMiddleware([
        RejectSoftDeletedAuthenticatedUser::class,
        BlockDuringMaintenance::class,
        RejectExpiredTherapistSubscription::class,
        RecordUserLastSeen::class,
    ]);

// Every other verb: Route::fallback() is GET-only, and without this the router's alternate-verb
// check would answer 405 for any unknown POST. No web group at all, so no session and no CSRF 419:
// the page shows the guest version.
Route::match(['POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'], '{fallbackPlaceholder}', NotFoundFallbackController::class)
    ->where('fallbackPlaceholder', '.*')
    ->fallback()
    ->withoutMiddleware('web');
