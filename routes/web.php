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
use App\Http\Controllers\PublicSite\AppointmentLinkController;
use App\Http\Controllers\PublicSite\BlogController;
use App\Http\Controllers\PublicSite\BlogMediaController;
use App\Http\Controllers\PublicSite\BlogPreviewController;
use App\Http\Controllers\PublicSite\BlogSeoController;
use App\Http\Controllers\PublicSite\BookingManageController;
use App\Http\Controllers\PublicSite\BookingPublicController;
use App\Http\Controllers\PublicSite\ContactController;
use App\Http\Controllers\PublicSite\CsrfTokenController;
use App\Http\Controllers\PublicSite\ExerciseShareController;
use App\Http\Controllers\PublicSite\HomeController;
use App\Http\Controllers\PublicSite\TherapistPhotoController;
use App\Http\Controllers\PublicSite\WaitingListController;
use App\Http\Controllers\Rum\WebVitalsBeaconController;
use App\Http\Controllers\Spa\SpaController;
use App\Http\Controllers\Webhooks\MetaWhatsAppWebhookController;
use App\Http\Controllers\Webhooks\TwilioStatusCallbackController;
use App\Http\Controllers\Whish\WhishCallbackController;
use App\Http\Middleware\BookingJsonRedirect;
use App\Http\Middleware\BookingPublicPage;
use App\Http\Middleware\EnsureReactPreviewEnabled;
use App\Http\Middleware\MarkExerciseShareResponse;
use App\Http\Middleware\PrivatePageHeaders;
use App\Http\Middleware\ProtectContactForm;
use App\Http\Middleware\RedirectArabicBlog;
use App\Http\Middleware\ResolvePublicLocale;
use App\Http\Middleware\SetPublicLocale;
use App\Http\Middleware\VerifyMetaWebhookSignature;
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

// The patient panel is cut over, so the old preview URL goes to the live one.
Route::middleware('web')
    ->get('/next/patient-dashboard/{path?}', function (?string $path = null) {
        $target = '/patient-dashboard'.(filled($path) ? '/'.$path : '');
        $query = request()->getQueryString();

        return redirect($target.($query !== null && $query !== '' ? '?'.$query : ''));
    })
    ->where('path', '.*')
    ->name('spa.patient.redirect');

// React login (page loop X1). Guests are allowed; the panel routes below stay behind auth.
Route::middleware(['web', EnsureReactPreviewEnabled::class])
    ->get('/next/login', [SpaController::class, 'login'])
    ->name('spa.login');

Route::middleware(['web', EnsureReactPreviewEnabled::class])->group(function (): void {
    Route::get('/next/forgot-password', [SpaController::class, 'guestAuth'])->name('spa.forgot-password');
    Route::get('/next/verify-reset-otp', [SpaController::class, 'guestAuth'])->name('spa.reset-otp');
    Route::get('/next/reset-password/{token}', [SpaController::class, 'guestAuth'])->name('spa.reset-password');
    Route::get('/next/two-factor-challenge', [SpaController::class, 'guestAuth'])->name('spa.two-factor');
    Route::get('/next/activate/{token}', [SpaController::class, 'activate'])
        ->where('token', '[A-Za-z0-9]+')
        ->name('spa.activate');
    Route::get('/next/book/{slug}/{path?}', [SpaController::class, 'booking'])
        ->middleware([BookingPublicPage::class, PrivatePageHeaders::class])
        ->where(['slug' => '[A-Za-z0-9]+(?:-[A-Za-z0-9]+)*', 'path' => '.*'])
        ->name('spa.booking');
    Route::get('/next/booking/{token}/{path?}', [SpaController::class, 'booking'])
        ->middleware([BookingPublicPage::class, PrivatePageHeaders::class])
        ->where(['token' => '[A-Za-z0-9_-]{20,128}', 'path' => '.*'])
        ->name('spa.booking.manage');
    Route::get('/next/map/{code}', [SpaController::class, 'appointmentLink'])
        ->middleware(PrivatePageHeaders::class)
        ->where(['code' => '[A-Za-z0-9_-]{22}'])
        ->name('spa.appointment-map');
    Route::get('/next/contact/{code}', [SpaController::class, 'appointmentLink'])
        ->middleware(PrivatePageHeaders::class)
        ->where(['code' => '[A-Za-z0-9_-]{22}'])
        ->name('spa.appointment-contact');
    Route::get('/next/e/{token}', [SpaController::class, 'exerciseShare'])
        ->middleware(MarkExerciseShareResponse::class)
        ->where(['token' => '[A-Za-z0-9]{1,128}'])
        ->name('spa.exercise-share');
    Route::get('/next/errors/{code}', [SpaController::class, 'errorPage'])
        ->where(['code' => '401|402|403|404|419|429|500|503'])
        ->name('spa.error');
});

Route::middleware(['web', EnsureReactPreviewEnabled::class, 'auth'])->group(function (): void {
    Route::get('/next/user/confirm-password', [SpaController::class, 'signedInAuth'])->name('spa.confirm-password');
    Route::get('/next/email/verify', [SpaController::class, 'signedInAuth'])->name('spa.verify-email');
});

// React SPA preview (migration Phase 1.5): /next/{panel path} mirrors the Filament URLs and is gated by
// REACT_PREVIEW. Each panel keeps its own role middleware, exactly as the Filament panel does.
Route::middleware(['web', EnsureReactPreviewEnabled::class, 'auth'])
    ->prefix('next')
    ->name('spa.')
    ->group(function (): void {
        Route::get('/admin-dashboard/{path?}', SpaController::class)
            ->where('path', '.*')
            ->defaults('panel', 'admin')
            ->middleware(EnsureUserIsAdmin::class)
            ->name('admin');

        Route::get('/physio-dashboard/{path?}', SpaController::class)
            ->where('path', '.*')
            ->defaults('panel', 'physio')
            ->middleware(EnsureUserIsPhysioTherapist::class)
            ->name('physio');

        // Phase 1.7 dev-only showcase of the shared components (router.tsx registers it only in Vite dev).
        if (app()->isLocal()) {
            Route::get('/_components', SpaController::class)
                ->defaults('panel', 'physio')
                ->name('components');
        }
    });

// Map and contact buttons of WhatsApp appointment messages. The code is unguessable, holds no id or
// phone, and expires 7 days after the appointment.
Route::middleware([PrivatePageHeaders::class, 'throttle:appointment-links'])
    ->where(['code' => '[A-Za-z0-9_-]{22}'])
    ->name('appointment-links.')
    ->group(function (): void {
        Route::get('/map/{code}', [AppointmentLinkController::class, 'map'])->name('map');
        Route::get('/contact/{code}', [AppointmentLinkController::class, 'contact'])->name('contact');
    });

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

// Online booking, public flow (spec 7). Outside the {locale} prefix: the language comes from the
// tl_locale cookie. 404 while BOOKING_ENABLED is off. BookingPublicPage runs before the throttle (its
// place in the middleware priority list, bootstrap/app.php), so a disabled link is never counted, and
// before PrivatePageHeaders, so that 404 keeps the default headers. PrivatePageHeaders runs before the
// throttle, so its 429 is private too.
Route::middleware([BookingJsonRedirect::class, 'web', BookingPublicPage::class, PrivatePageHeaders::class, 'throttle:booking-public'])
    ->prefix('book/{slug}')
    ->where(['slug' => '[A-Za-z0-9]+(?:-[A-Za-z0-9]+)*'])
    ->name('booking.public.')
    ->group(function (): void {
        Route::get('/', [BookingPublicController::class, 'landing'])->name('landing');
        Route::post('/type', [BookingPublicController::class, 'chooseType'])->name('type');
        Route::get('/location', [BookingPublicController::class, 'location'])->name('location');
        Route::post('/location', [BookingPublicController::class, 'chooseLocation'])->name('location.choose');
        Route::get('/time', [BookingPublicController::class, 'time'])->name('time');
        Route::post('/time', [BookingPublicController::class, 'chooseSlot'])->name('time.choose');
        Route::get('/times', [BookingPublicController::class, 'times'])->name('times');
        Route::get('/details', [BookingPublicController::class, 'details'])->name('details');
        Route::post('/details', [BookingPublicController::class, 'saveDetails'])->name('details.save');
        Route::post('/details/new', [BookingPublicController::class, 'continueAsNew'])->name('details.new');
        Route::get('/code', [BookingPublicController::class, 'code'])->name('code');
        Route::post('/code', [BookingPublicController::class, 'verifyCode'])->name('code.verify');
        Route::get('/review', [BookingPublicController::class, 'review'])->name('review');
        Route::post('/review', [BookingPublicController::class, 'submit'])->name('submit');
        Route::get('/done', [BookingPublicController::class, 'done'])->name('done');
        // The language switch of a screen answered straight from a post (a notice, "This time was just taken").
        Route::get('/screen', [BookingPublicController::class, 'screen'])->name('screen');
    });

// The patient's private manage link (spec 13). Same wrapper: flag 404 before the throttle, noindex, no
// referrer, no cache.
Route::middleware([BookingJsonRedirect::class, 'web', BookingPublicPage::class, PrivatePageHeaders::class, 'throttle:booking-public'])
    ->prefix('booking/{token}')
    ->where(['token' => '[A-Za-z0-9_-]{20,128}'])
    ->name('booking.manage.')
    ->group(function (): void {
        Route::get('/', [BookingManageController::class, 'show'])->name('show');
        Route::get('/cancel/{kind}', [BookingManageController::class, 'confirm'])->where('kind', 'request|appointment')->name('confirm');
        Route::post('/cancel/{kind}', [BookingManageController::class, 'cancel'])->where('kind', 'request|appointment')->name('cancel');
        Route::get('/calendar/google', [BookingManageController::class, 'calendar'])->name('calendar');
    });
