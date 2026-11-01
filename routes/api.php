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
use App\Http\Controllers\Api\Admin\ContactSubmissionUnviewedCountController;
use App\Http\Controllers\Api\MeController;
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

    Route::prefix('admin')
        ->name('api.admin.')
        ->middleware(EnsureUserIsAdmin::class)
        ->group(function () use ($shellRoutes): void {
            Route::get('/notifications/unread-count', NotificationUnreadCountController::class)
                ->name('notifications.unread-count');

            $shellRoutes('admin');
            Route::get('/contact-submissions/unviewed-count', ContactSubmissionUnviewedCountController::class)
                ->name('contact-submissions.unviewed-count');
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
        });
});
