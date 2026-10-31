<?php

declare(strict_types=1);

use App\Core\Auth\Middleware\EnsureUserIsAdmin;
use App\Core\Auth\Middleware\EnsureUserIsPatient;
use App\Core\Auth\Middleware\EnsureUserIsPhysioTherapist;
use App\Http\Controllers\Api\Admin\AdminHomeController;
use App\Http\Controllers\Api\Admin\AdminPatientListController;
use App\Http\Controllers\Api\Admin\AdminPatientStoreController;
use App\Http\Controllers\Api\Admin\AdminPlanOptionsController;
use App\Http\Controllers\Api\Admin\AdminTherapistListController;
use App\Http\Controllers\Api\Admin\AdminTherapistOptionsController;
use App\Http\Controllers\Api\Admin\AdminTherapistStoreController;
use App\Http\Controllers\Api\Auth\SpaAuthController;
use App\Http\Controllers\Api\Me\MeProfileController;
use App\Http\Controllers\Api\Notifications\NotificationInboxController;
use App\Http\Controllers\Api\Notifications\NotificationMarkAllAsReadController;
use App\Http\Controllers\Api\Notifications\NotificationMarkAsReadController;
use App\Http\Controllers\Api\Notifications\NotificationUnreadCountController;
use App\Http\Controllers\Api\Patient\PatientHomeController;
use App\Http\Controllers\Api\Physio\PhysioAppointmentDestroyController;
use App\Http\Controllers\Api\Physio\PhysioAppointmentScheduleController;
use App\Http\Controllers\Api\Physio\PhysioAppointmentShowController;
use App\Http\Controllers\Api\Physio\PhysioAppointmentStatusController;
use App\Http\Controllers\Api\Physio\PhysioAppointmentStoreController;
use App\Http\Controllers\Api\Physio\PhysioAppointmentUpdateController;
use App\Http\Controllers\Api\Physio\PhysioAppointmentsCalendarController;
use App\Http\Controllers\Api\Physio\PhysioHomeController;
use App\Http\Controllers\Api\Physio\PhysioPatientAppointmentsController;
use App\Http\Controllers\Api\Physio\PhysioPatientCaseListController;
use App\Http\Controllers\Api\Physio\PhysioPatientCaseShowController;
use App\Http\Controllers\Api\Physio\PhysioPatientCaseStoreController;
use App\Http\Controllers\Api\Physio\PhysioPatientListController;
use App\Http\Controllers\Api\Physio\PhysioPatientShowController;
use App\Http\Controllers\Api\Physio\PhysioPatientStoreController;
use App\Http\Controllers\Api\Physio\PhysioPracticeSettingsController;
use App\Http\Controllers\Api\Physio\PhysioSubscriptionStatusController;
use App\Http\Controllers\Api\Physio\PhysioTherapistLocationsController;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| React SPA JSON (same-origin session / web middleware stack)
|--------------------------------------------------------------------------
*/

Route::prefix('api')->group(function (): void {
    Route::get('/health', static function (): JsonResponse {
        return response()->json([
            'ok' => true,
            'service' => 'theralink-api',
        ]);
    })->name('api.health');

    Route::get('/auth/session', [SpaAuthController::class, 'session'])
        ->middleware('auth')
        ->name('api.auth.session');

    Route::middleware(['auth', 'throttle:api'])->group(function (): void {
        Route::get('/me/profile', [MeProfileController::class, 'show'])->name('api.me.profile.show');
        Route::patch('/me/profile', [MeProfileController::class, 'update'])->name('api.me.profile.update');

        Route::get('/notifications', NotificationInboxController::class)->name('api.notifications.index');
        Route::get('/notifications/unread-count', NotificationUnreadCountController::class)
            ->name('api.notifications.unread-count');
        Route::post('/notifications/mark-all-read', NotificationMarkAllAsReadController::class)
            ->name('api.notifications.mark-all-read');
        Route::post('/notifications/{notification}/read', NotificationMarkAsReadController::class)
            ->whereNumber('notification')
            ->name('api.notifications.read');
    });

    Route::middleware(['auth', 'throttle:api', EnsureUserIsAdmin::class])
        ->prefix('admin')
        ->group(function (): void {
            Route::get('/home', AdminHomeController::class)->name('api.admin.home');
            Route::get('/plans', AdminPlanOptionsController::class)->name('api.admin.plans.index');
            Route::get('/therapist-options', AdminTherapistOptionsController::class)
                ->name('api.admin.therapist-options');
            Route::get('/therapists', AdminTherapistListController::class)->name('api.admin.therapists.index');
            Route::post('/therapists', AdminTherapistStoreController::class)->name('api.admin.therapists.store');
            Route::get('/patients', AdminPatientListController::class)->name('api.admin.patients.index');
            Route::post('/patients', AdminPatientStoreController::class)->name('api.admin.patients.store');
        });

    Route::middleware(['auth', 'throttle:api', EnsureUserIsPhysioTherapist::class])
        ->prefix('physio')
        ->group(function (): void {
            Route::get('/home', PhysioHomeController::class)->name('api.physio.home');
            Route::get('/patients', PhysioPatientListController::class)->name('api.physio.patients.index');
            Route::post('/patients', PhysioPatientStoreController::class)->name('api.physio.patients.store');
            Route::get('/patients/{patient}', PhysioPatientShowController::class)
                ->name('api.physio.patients.show');
            Route::get('/patients/{patient}/cases', PhysioPatientCaseListController::class)
                ->name('api.physio.patients.cases.index');
            Route::post('/patients/{patient}/cases', PhysioPatientCaseStoreController::class)
                ->name('api.physio.patients.cases.store');
            Route::get('/patients/{patient}/cases/{case}', PhysioPatientCaseShowController::class)
                ->name('api.physio.patients.cases.show');
            Route::get('/appointments/calendar', PhysioAppointmentsCalendarController::class)
                ->name('api.physio.appointments.calendar');
            Route::get('/appointments/locations', PhysioTherapistLocationsController::class)
                ->name('api.physio.appointments.locations');
            Route::post('/appointments', PhysioAppointmentStoreController::class)
                ->name('api.physio.appointments.store');
            Route::get('/appointments/{appointment}', PhysioAppointmentShowController::class)
                ->name('api.physio.appointments.show');
            Route::patch('/appointments/{appointment}', PhysioAppointmentUpdateController::class)
                ->name('api.physio.appointments.update');
            Route::patch('/appointments/{appointment}/schedule', PhysioAppointmentScheduleController::class)
                ->name('api.physio.appointments.schedule');
            Route::post('/appointments/{appointment}/{action}', PhysioAppointmentStatusController::class)
                ->whereIn('action', ['complete', 'cancel', 'miss', 'revert-scheduled'])
                ->name('api.physio.appointments.status');
            Route::delete('/appointments/{appointment}', PhysioAppointmentDestroyController::class)
                ->name('api.physio.appointments.destroy');
            Route::get('/patients/{patient}/appointments', PhysioPatientAppointmentsController::class)
                ->name('api.physio.patients.appointments');
            Route::get('/settings/practice', [PhysioPracticeSettingsController::class, 'show'])
                ->name('api.physio.settings.practice.show');
            Route::patch('/settings/timezone', [PhysioPracticeSettingsController::class, 'updateTimezone'])
                ->name('api.physio.settings.timezone');
            Route::patch('/settings/currency', [PhysioPracticeSettingsController::class, 'updateCurrency'])
                ->name('api.physio.settings.currency');
            Route::get('/subscription', PhysioSubscriptionStatusController::class)
                ->name('api.physio.subscription.status');
        });

    Route::middleware(['auth', 'throttle:api', EnsureUserIsPatient::class])
        ->prefix('patient')
        ->group(function (): void {
            Route::get('/home', PatientHomeController::class)->name('api.patient.home');
        });
});

