<?php

use App\Core\Auth\Http\Controllers\ResetPasswordController;
use App\Core\Auth\Middleware\EnsureUserIsAdmin;
use App\Core\Auth\Middleware\EnsureUserIsPhysioTherapist;
use App\Domains\Exercises\Enums\ExerciseApiPanel;
use App\Http\Controllers\Auth\ActivateAccountController;
use App\Http\Controllers\Auth\PasswordRecoveryController;
use App\Http\Controllers\CspViolationReportController;
use App\Http\Controllers\Exercises\ExerciseLibraryJsonController;
use App\Http\Controllers\Exercises\ExerciseSessionUsageJsonController;
use App\Http\Controllers\PublicSite\BlogController;
use App\Http\Controllers\PublicSite\BlogMediaController;
use App\Http\Controllers\PublicSite\BlogPreviewController;
use App\Http\Controllers\PublicSite\BlogSeoController;
use App\Http\Controllers\PublicSite\ContactController;
use App\Http\Controllers\PublicSite\CsrfTokenController;
use App\Http\Controllers\PublicSite\ExerciseShareController;
use App\Http\Controllers\PublicSite\HomeController;
use App\Http\Controllers\PublicSite\PublicReactPreviewController;
use App\Http\Controllers\PublicSite\WaitingListController;
use App\Http\Middleware\EnsurePublicReactPreviewEnabled;
use App\Http\Controllers\Rum\WebVitalsBeaconController;
use App\Http\Controllers\Spa\SpaController;
use App\Http\Controllers\Webhooks\TwilioStatusCallbackController;
use App\Http\Controllers\Whish\WhishCallbackController;
use App\Http\Middleware\MarkExerciseShareResponse;
use App\Http\Middleware\ProtectContactForm;
use App\Http\Middleware\RedirectArabicBlog;
use App\Http\Middleware\ResolvePublicLocale;
use App\Http\Middleware\SetPublicLocale;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Http\Controllers\NewPasswordController;

Route::post('/csp-violation-report', CspViolationReportController::class)
    ->middleware('throttle:30,1')
    ->name('csp.violation-report');

Route::post('/rum/web-vitals', WebVitalsBeaconController::class)
    ->middleware('throttle:60,1')
    ->name('rum.web-vitals');

Route::middleware(['web', ResolvePublicLocale::class])->group(function (): void {
    Route::any('/', fn (): never => throw new LogicException('ResolvePublicLocale should have redirected.'));
    Route::any('home', fn (): never => throw new LogicException('ResolvePublicLocale should have redirected.'));
    Route::any('about', fn (): never => throw new LogicException('ResolvePublicLocale should have redirected.'));
    Route::any('contact', fn (): never => throw new LogicException('ResolvePublicLocale should have redirected.'));
    Route::any('policies', fn (): never => throw new LogicException('ResolvePublicLocale should have redirected.'));
    Route::any('blog', fn (): never => throw new LogicException('ResolvePublicLocale should have redirected.'));
    Route::any('blog/{slug}', fn (): never => throw new LogicException('ResolvePublicLocale should have redirected.'));
});

Route::middleware('web')->group(function (): void {
    Route::get('/sitemap.xml', [BlogSeoController::class, 'sitemap'])->name('sitemap');
    Route::get('/llms.txt', [BlogSeoController::class, 'llms'])->name('llms');
    Route::get('/media/blog/{postUuid}/{imageUuid}/{variant}.webp', BlogMediaController::class)
        ->where([
            'postUuid' => '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[1-5][0-9a-fA-F]{3}-[89abAB][0-9a-fA-F]{3}-[0-9a-fA-F]{12}',
            'imageUuid' => '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[1-5][0-9a-fA-F]{3}-[89abAB][0-9a-fA-F]{3}-[0-9a-fA-F]{12}',
            'variant' => 'hero|card',
        ])
        ->name('blog.media');

    Route::prefix('{locale}')
        ->where(['locale' => 'en|ar'])
        ->middleware([RedirectArabicBlog::class, SetPublicLocale::class])
        ->group(function (): void {
            Route::get('/home', HomeController::class)->name('public.home');
            Route::view('/about', 'public.about')->name('about');
            Route::view('/policies', 'public.policies')->name('policies');
            Route::get('/contact', [ContactController::class, 'show'])->name('contact.show');
            Route::post('/contact', [ContactController::class, 'store'])
                ->middleware([ProtectContactForm::class, 'throttle:contact'])
                ->name('contact.store');
            Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
            Route::get('/blog/feed', [BlogSeoController::class, 'feed'])->name('blog.feed');
            Route::get('/blog/category/{slug}', [BlogController::class, 'category'])->name('blog.category');
            Route::get('/blog/{slug}', [BlogController::class, 'article'])->name('blog.show');
        });

    Route::get('/blog-preview/{post}', BlogPreviewController::class)
        ->middleware(['signed', 'auth', EnsureUserIsAdmin::class])
        ->whereUuid('post')
        ->name('blog.preview');

    Route::get('/blog-preview/{post}/open', [BlogPreviewController::class, 'open'])
        ->middleware(['auth', EnsureUserIsAdmin::class])
        ->whereUuid('post')
        ->name('blog.preview.open');

    Route::get('/csrf-token', CsrfTokenController::class)->name('csrf-token');

    // Batch J1 — public React shadow preview (Blade remains production).
    Route::prefix('__react/{locale}')
        ->where(['locale' => 'en|ar'])
        ->middleware([EnsurePublicReactPreviewEnabled::class, SetPublicLocale::class])
        ->group(function (): void {
            Route::get('/{page?}', PublicReactPreviewController::class)
                ->where(['page' => 'home|about|policies|contact'])
                ->name('public.react.preview');
        });

    Route::post('/waiting-list', [WaitingListController::class, 'store'])
        ->middleware('throttle:waiting-list')
        ->name('waiting-list.store');

    Route::post('/webhooks/twilio/status', TwilioStatusCallbackController::class)
        ->middleware('throttle:120,1')
        ->name('webhooks.twilio.status');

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
        ->name('activate.store');
});

// Public "Play animation" page of an exercise in a patient's program PDF. No login; the token is the key.
Route::middleware(['web', MarkExerciseShareResponse::class, 'throttle:exercise-share'])
    ->prefix('e/{token}')
    ->where(['token' => '[A-Za-z0-9]{1,128}'])
    ->group(function (): void {
        Route::get('/', [ExerciseShareController::class, 'show'])->name('exercise-share.show');
        Route::get('/media', [ExerciseShareController::class, 'media'])->name('exercise-share.media');
        Route::get('/download', [ExerciseShareController::class, 'download'])->name('exercise-share.download');
    });

Route::middleware(array_merge(config('fortify.middleware', ['web']), ['guest:web']))->group(function (): void {
    Route::get('/forgot-password', [PasswordRecoveryController::class, 'showForgotForm'])
        ->name('password'.'.'.'request');

    Route::post('/forgot-password', [PasswordRecoveryController::class, 'sendRecovery'])
        ->name('password'.'.'.'email');

    Route::get('/verify-reset-otp', [PasswordRecoveryController::class, 'showOtpForm'])
        ->name('password.otp.show');

    Route::post('/verify-reset-otp/resend', [PasswordRecoveryController::class, 'resendOtp'])
        ->name('password.otp.resend');

    Route::post('/verify-reset-otp', [PasswordRecoveryController::class, 'verifyOtp'])
        ->name('password.otp.verify');

    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password'.'.'.'reset');

    Route::post('/reset-password', [ResetPasswordController::class, 'store'])
        ->name('password'.'.'.'update');
});

Route::middleware(['web', 'auth', EnsureUserIsPhysioTherapist::class])
    ->prefix('physio-api')
    ->group(function (): void {
        Route::get('/exercises', ExerciseLibraryJsonController::class)
            ->defaults('panel', ExerciseApiPanel::Physio->value)
            ->middleware('throttle:exercises-api')
            ->name('physio.api.exercises');

        Route::get('/exercises/{exercise}/session-usage', ExerciseSessionUsageJsonController::class)
            ->defaults('panel', ExerciseApiPanel::Physio->value)
            ->middleware('throttle:exercises-api')
            ->whereNumber('exercise')
            ->name('physio.api.exercises.session-usage');
    });

Route::middleware(['web', 'auth', EnsureUserIsAdmin::class])
    ->prefix('admin-api')
    ->group(function (): void {
        Route::get('/exercises', ExerciseLibraryJsonController::class)
            ->defaults('panel', ExerciseApiPanel::Admin->value)
            ->middleware('throttle:exercises-api')
            ->name('admin.api.exercises');

        Route::get('/exercises/{exercise}/session-usage', ExerciseSessionUsageJsonController::class)
            ->defaults('panel', ExerciseApiPanel::Admin->value)
            ->middleware('throttle:exercises-api')
            ->whereNumber('exercise')
            ->name('admin.api.exercises.session-usage');
    });

require __DIR__.'/spa-api.php';
require __DIR__.'/spa-api-batch-h.php';
require __DIR__.'/spa-api-wave1.php';
require __DIR__.'/spa-api-wave2.php';
require __DIR__.'/spa-api-wave3.php';
require __DIR__.'/legacy-panel-exports.php';

// React SPA shell under /app/* (client router). Phase 5: panels are SPA-only.
Route::get('/app/{any?}', SpaController::class)
    ->where('any', '.*')
    ->name('spa');
