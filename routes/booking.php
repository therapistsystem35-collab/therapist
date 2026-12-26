<?php

use App\Http\Controllers\PublicSite\AppointmentLinkController;
use App\Http\Controllers\PublicSite\BookingManageController;
use App\Http\Controllers\PublicSite\BookingPublicController;
use App\Http\Controllers\PublicSite\ExerciseShareController;
use App\Http\Middleware\BookingJsonRedirect;
use App\Http\Middleware\BookingPublicPage;
use App\Http\Middleware\MarkExerciseShareResponse;
use App\Http\Middleware\PrivatePageHeaders;
use Illuminate\Support\Facades\Route;

/*
| Online booking, the manage link, appointment links and exercise share pages.
| Loaded from bootstrap/app.php inside the `web` middleware
| group, like routes/web.php.
*/

// Public "Play animation" page of an exercise in a patient's program PDF. No login; the token is the key.
Route::middleware(['web', MarkExerciseShareResponse::class, 'throttle:exercise-share'])
    ->prefix('e/{token}')
    ->where(['token' => '[A-Za-z0-9]{1,128}'])
    ->group(function (): void {
        Route::get('/', [ExerciseShareController::class, 'show'])->name('exercise-share.show');
        Route::get('/media', [ExerciseShareController::class, 'media'])->name('exercise-share.media');
        Route::get('/download', [ExerciseShareController::class, 'download'])->name('exercise-share.download');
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

// Online booking, public flow (spec 7). Outside the {locale} prefix: the language comes from the
// tl_locale cookie. 404 while BOOKING_ENABLED is off. BookingPublicPage runs before the throttle (its
// place in the middleware priority list, bootstrap/app.php), so a disabled link is never counted, and
// before PrivatePageHeaders, so that 404 keeps the default headers. PrivatePageHeaders runs before the
// throttle, so its 429 is private too.
Route::middleware(['web', BookingPublicPage::class, PrivatePageHeaders::class, 'throttle:booking-public', BookingJsonRedirect::class])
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
        Route::get('/patient', [BookingPublicController::class, 'patient'])->name('patient');
        Route::post('/patient', [BookingPublicController::class, 'choosePatient'])->name('patient.choose');
        Route::get('/code', [BookingPublicController::class, 'code'])->name('code');
        Route::post('/code', [BookingPublicController::class, 'verifyCode'])->name('code.verify');
        Route::get('/review', [BookingPublicController::class, 'review'])->name('review');
        Route::post('/review', [BookingPublicController::class, 'submit'])->name('submit');
        Route::get('/done', [BookingPublicController::class, 'done'])->name('done');
        // The language switch of a screen answered straight from a post (a notice, "This time was just taken").
        Route::get('/screen', [BookingPublicController::class, 'screen'])->name('screen');
    });

// The Accept and Reject buttons of the time proposed message. Same wrapper and token as the manage link.
// Opening one writes nothing (link previewers and bots open links): the page shows the proposal with that
// choice highlighted, and the patient taps once to confirm.
Route::middleware(['web', BookingPublicPage::class, PrivatePageHeaders::class, 'throttle:booking-public', BookingJsonRedirect::class])
    ->prefix('booking')
    ->where(['token' => '[A-Za-z0-9_-]{20,128}'])
    ->name('booking.manage.')
    ->group(function (): void {
        Route::get('/accept/{token}', [BookingManageController::class, 'choice'])->defaults('choice', 'accept')->name('accept');
        Route::get('/reject/{token}', [BookingManageController::class, 'choice'])->defaults('choice', 'reject')->name('reject');
    });

// The patient's private manage link (spec 13). Same wrapper: flag 404 before the throttle, noindex, no
// referrer, no cache.
Route::middleware(['web', BookingPublicPage::class, PrivatePageHeaders::class, 'throttle:booking-public', BookingJsonRedirect::class])
    ->prefix('booking/{token}')
    ->where(['token' => '[A-Za-z0-9_-]{20,128}'])
    ->name('booking.manage.')
    ->group(function (): void {
        Route::get('/', [BookingManageController::class, 'show'])->name('show');
        Route::get('/cancel/{kind}', [BookingManageController::class, 'confirm'])->where('kind', 'request|appointment')->name('confirm');
        Route::post('/cancel/{kind}', [BookingManageController::class, 'cancel'])->where('kind', 'request|appointment')->name('cancel');
        Route::post('/proposal/{answer}', [BookingManageController::class, 'answer'])->where('answer', 'confirm|decline')->name('proposal');
        Route::get('/change', [BookingManageController::class, 'change'])->name('change');
        Route::post('/change', [BookingManageController::class, 'applyChange'])->name('change.apply');
        Route::get('/calendar/google', [BookingManageController::class, 'calendar'])->name('calendar');
    });
