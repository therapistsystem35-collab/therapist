<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| JSON API for the React SPA (migration Phase 1.4)
|--------------------------------------------------------------------------
|
| Prefix /api, middleware group `api` (bootstrap/app.php: Sanctum stateful + no-store + last seen).
| Auth is the normal web session (Sanctum stateful, same domain), so the Blade login works here.
|
| Conventions:
| - Each panel group uses the same role middleware as its Filament panel. Physio also enforces the
|   subscription lockout (EnsureUserIsPhysioTherapist answers 403 JSON when locked out).
| - Controllers live in app/Http/Controllers/Api/{Admin,Physio,Patient} (Shared for endpoints used by
|   every panel) and stay thin: authorize → *Rules validation → DTO → existing Action → JsonResource.
| - Validation errors use Laravel's default 422 shape with the same field names as the Livewire forms.
| - Record IDs in paths and payloads are EncryptedId strings, never raw database ids.
| - Exports, PDFs and print views stay server-rendered; the SPA only calls their existing routes.
|
*/

use App\Core\Auth\Middleware\EnsureUserIsAdmin;
use App\Core\Auth\Middleware\EnsureUserIsPatient;
use App\Core\Auth\Middleware\EnsureUserIsPhysioTherapist;
use App\Http\Controllers\Api\Admin\AdminUserController;
use App\Http\Controllers\Api\Admin\ContactSubmissionUnviewedCountController;
use App\Http\Controllers\Api\Admin\DashboardController;
use App\Http\Controllers\Api\MeController;
use App\Http\Controllers\Api\MeNotificationsController;
use App\Http\Controllers\Api\MePasswordController;
use App\Http\Controllers\Api\Patient\PatientBookingController;
use App\Http\Controllers\Api\Patient\PatientCaseController;
use App\Http\Controllers\Api\Patient\PatientExportsController;
use App\Http\Controllers\Api\Patient\PatientHomeController;
use App\Http\Controllers\Api\Patient\PatientProfileController;
use App\Http\Controllers\Api\Patient\PatientThemeController;
use App\Http\Controllers\Api\Patient\PatientTherapistController;
use App\Http\Controllers\Api\Physio\BriefUsageController;
use App\Http\Controllers\Api\Physio\DailyBriefingController;
use App\Http\Controllers\Api\Physio\GlobalPopupsController;
use App\Http\Controllers\Api\Physio\PanelThemeController;
use App\Http\Controllers\Api\Shared\ExportDownloadUrlController;
use App\Http\Controllers\Api\Shared\NotificationUnreadCountController;
use App\Http\Controllers\Api\Shared\ShellController;
use Illuminate\Support\Facades\Route;

/*
 * Shell endpoints every panel has (Phase 1.6): sidebar/header data, unread badge, export auto-download.
 * `panel` default tells ShellController which Filament panel's navigation to read.
 */
$shellRoutes = static function (string $panel): void {
    Route::get('/shell', ShellController::class)->defaults('panel', $panel)->name('shell');
    Route::post('/notifications/{notification}/export-download', ExportDownloadUrlController::class)
        ->whereNumber('notification')
        ->name('notifications.export-download');
};

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () use ($shellRoutes): void {
    Route::get('/me', MeController::class)->name('api.me');
    Route::put('/me/password', MePasswordController::class)->name('api.me.password');
    Route::get('/me/notifications', [MeNotificationsController::class, 'index'])->name('api.me.notifications.index');
    Route::post('/me/notifications/read', [MeNotificationsController::class, 'read'])->name('api.me.notifications.read');
    Route::post('/me/notifications/read-all', [MeNotificationsController::class, 'readAll'])->name('api.me.notifications.read-all');
    Route::delete('/me/notifications', [MeNotificationsController::class, 'destroy'])->name('api.me.notifications.destroy');
    Route::get('/me/notifications/{notification}', [MeNotificationsController::class, 'show'])->name('api.me.notifications.show');

    Route::prefix('admin')
        ->name('api.admin.')
        ->middleware(EnsureUserIsAdmin::class)
        ->group(function () use ($shellRoutes): void {
            Route::get('/notifications/unread-count', NotificationUnreadCountController::class)
                ->name('notifications.unread-count');

            $shellRoutes('admin');
            Route::get('/contact-submissions/unviewed-count', ContactSubmissionUnviewedCountController::class)
                ->name('contact-submissions.unviewed-count');
            Route::get('/dashboard', [DashboardController::class, 'show'])->name('dashboard');
            Route::post('/dashboard/online-accounts', [DashboardController::class, 'onlineAccounts'])
                ->name('dashboard.online-accounts');
            Route::get('/admins', [AdminUserController::class, 'index'])->name('admins.index');
            Route::post('/admins', [AdminUserController::class, 'store'])->name('admins.store');
            Route::put('/admins/{admin}', [AdminUserController::class, 'update'])->name('admins.update');
        });

    Route::prefix('physio')
        ->name('api.physio.')
        ->middleware(EnsureUserIsPhysioTherapist::class)
        ->group(function () use ($shellRoutes): void {
            Route::get('/notifications/unread-count', NotificationUnreadCountController::class)
                ->name('notifications.unread-count');

            $shellRoutes('physio');
            Route::put('/panel-theme', PanelThemeController::class)->name('panel-theme');
            Route::get('/brief-usage', BriefUsageController::class)->name('brief-usage');
            Route::get('/popups', [GlobalPopupsController::class, 'show'])->name('popups');
            Route::post('/popups/referral-gift/dismiss', [GlobalPopupsController::class, 'dismissReferralGift'])
                ->name('popups.referral-gift.dismiss');
            Route::post('/popups/expiry-notice/dismiss', [GlobalPopupsController::class, 'dismissExpiryNotice'])
                ->name('popups.expiry-notice.dismiss');
            Route::post('/daily-briefing', DailyBriefingController::class)->name('daily-briefing');
        });

    Route::prefix('patient')
        ->name('api.patient.')
        ->middleware(EnsureUserIsPatient::class)
        ->group(function () use ($shellRoutes): void {
            Route::get('/notifications/unread-count', NotificationUnreadCountController::class)
                ->name('notifications.unread-count');

            $shellRoutes('patient');
            Route::get('/home', [PatientHomeController::class, 'show'])->name('home.show');
            Route::get('/relationships/{patient}', [PatientTherapistController::class, 'show'])->name('relationships.show');
            Route::post('/relationships/{patient}/approve', [PatientHomeController::class, 'approve'])->name('relationships.approve');
            Route::post('/relationships/{patient}/decline', [PatientHomeController::class, 'decline'])->name('relationships.decline');
            Route::post('/relationships/{patient}/dismiss-notice', [PatientHomeController::class, 'dismissNotice'])->name('relationships.dismiss-notice');
            Route::get('/profile', [PatientProfileController::class, 'show'])->name('profile.show');
            Route::put('/profile/{patient}/reminders', [PatientProfileController::class, 'reminders'])->name('profile.reminders');
            Route::post('/profile/{patient}/transfer-access', [PatientProfileController::class, 'transfer'])->name('profile.transfer');
            Route::put('/profile/{patient}', [PatientProfileController::class, 'update'])->name('profile.update');
            Route::put('/theme', PatientThemeController::class)->name('theme');
            Route::get('/cases/{injury}', [PatientCaseController::class, 'show'])->name('cases.show');
            Route::get('/cases/{injury}/sessions/{session}/exercises', [PatientCaseController::class, 'exercises'])->name('cases.exercises');
            Route::post('/cases/{injury}/documents/{document}/url', [PatientCaseController::class, 'documentUrl'])->name('cases.documents.url');
            Route::post('/exports/case/{injury}', [PatientExportsController::class, 'caseReport'])->name('exports.case');
            Route::post('/exports/session/{session}', [PatientExportsController::class, 'sessionReport'])->name('exports.session');
            Route::get('/booking/options', [PatientBookingController::class, 'options'])->name('booking.options');
            Route::get('/booking/days', [PatientBookingController::class, 'days'])->name('booking.days');
            Route::get('/booking/slots', [PatientBookingController::class, 'slots'])->name('booking.slots');
            Route::get('/booking/mine', [PatientBookingController::class, 'mine'])->name('booking.mine');
            Route::post('/booking', [PatientBookingController::class, 'store'])->name('booking.store');
            Route::post('/booking/requests/{bookingRequest}/cancel', [PatientBookingController::class, 'cancelRequest'])->name('booking.requests.cancel');
            Route::post('/booking/requests/{bookingRequest}/cancel-appointment', [PatientBookingController::class, 'cancelAppointment'])->name('booking.requests.cancel-appointment');
        });
});
