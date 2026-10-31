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
use App\Http\Controllers\Api\Patient\PatientCaseShowController;
use App\Http\Controllers\Api\Patient\PatientHomeController;
use App\Http\Controllers\Api\Patient\PatientReportsAccessController;
use App\Http\Controllers\Api\Patient\PatientSessionExercisesController;
use App\Http\Controllers\Api\Patient\PatientTherapistShowController;
use App\Http\Controllers\Api\Physio\PhysioAppointmentDestroyController;
use App\Http\Controllers\Api\Physio\PhysioAppointmentScheduleController;
use App\Http\Controllers\Api\Physio\PhysioAppointmentShowController;
use App\Http\Controllers\Api\Physio\PhysioAppointmentStatusController;
use App\Http\Controllers\Api\Physio\PhysioAppointmentStoreController;
use App\Http\Controllers\Api\Physio\PhysioAppointmentUpdateController;
use App\Http\Controllers\Api\Physio\PhysioAppointmentsCalendarController;
use App\Http\Controllers\Api\Physio\PhysioHomeController;
use App\Http\Controllers\Api\Physio\PhysioCaseDocumentsController;
use App\Http\Controllers\Api\Physio\PhysioCaseMutationsController;
use App\Http\Controllers\Api\Physio\PhysioCasePainMapController;
use App\Http\Controllers\Api\Physio\PhysioCaseSessionsController;
use App\Http\Controllers\Api\Physio\PhysioCaseTemplatesController;
use App\Http\Controllers\Api\Physio\PhysioFormEntryFillController;
use App\Http\Controllers\Api\Physio\PhysioMedicalHistoryRecordsController;
use App\Http\Controllers\Api\Physio\PhysioMedicalHistoryShowController;
use App\Http\Controllers\Api\Physio\PhysioMedicalHistorySleepController;
use App\Http\Controllers\Api\Physio\PhysioPatientAppointmentsController;
use App\Http\Controllers\Api\Physio\PhysioPatientCaseListController;
use App\Http\Controllers\Api\Physio\PhysioPatientCaseShowController;
use App\Http\Controllers\Api\Physio\PhysioPatientCaseStoreController;
use App\Http\Controllers\Api\Physio\PhysioPatientListController;
use App\Http\Controllers\Api\Physio\PhysioPatientShowController;
use App\Http\Controllers\Api\Physio\PhysioPatientStoreController;
use App\Http\Controllers\Api\Physio\PhysioPracticeSettingsController;
use App\Http\Controllers\Api\Physio\PhysioSessionExercisesController;
use App\Http\Controllers\Api\Physio\PhysioSessionPaymentController;
use App\Http\Controllers\Api\Physio\PhysioSessionTemplatesController;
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
            Route::patch('/patients/{patient}/cases/{case}', [PhysioCaseMutationsController::class, 'update'])
                ->name('api.physio.patients.cases.update');
            Route::post('/patients/{patient}/cases/{case}/close', [PhysioCaseMutationsController::class, 'close'])
                ->name('api.physio.patients.cases.close');
            Route::post('/patients/{patient}/cases/{case}/reopen', [PhysioCaseMutationsController::class, 'reopen'])
                ->name('api.physio.patients.cases.reopen');
            Route::delete('/patients/{patient}/cases/{case}', [PhysioCaseMutationsController::class, 'destroy'])
                ->name('api.physio.patients.cases.destroy');

            Route::get('/patients/{patient}/cases/{case}/sessions', [PhysioCaseSessionsController::class, 'index'])
                ->name('api.physio.patients.cases.sessions.index');
            Route::post('/patients/{patient}/cases/{case}/sessions', [PhysioCaseSessionsController::class, 'store'])
                ->name('api.physio.patients.cases.sessions.store');
            Route::get('/patients/{patient}/cases/{case}/sessions/{session}', [PhysioCaseSessionsController::class, 'show'])
                ->name('api.physio.patients.cases.sessions.show');
            Route::patch('/patients/{patient}/cases/{case}/sessions/{session}', [PhysioCaseSessionsController::class, 'update'])
                ->name('api.physio.patients.cases.sessions.update');
            Route::delete('/patients/{patient}/cases/{case}/sessions/{session}', [PhysioCaseSessionsController::class, 'destroy'])
                ->name('api.physio.patients.cases.sessions.destroy');
            Route::patch('/patients/{patient}/cases/{case}/sessions/{session}/treatment', [PhysioCaseSessionsController::class, 'updateTreatment'])
                ->name('api.physio.patients.cases.sessions.treatment');
            Route::post('/patients/{patient}/cases/{case}/sessions/{session}/payments', PhysioSessionPaymentController::class)
                ->name('api.physio.patients.cases.sessions.payments.store');

            Route::get('/patients/{patient}/cases/{case}/documents', [PhysioCaseDocumentsController::class, 'index'])
                ->name('api.physio.patients.cases.documents.index');
            Route::post('/patients/{patient}/cases/{case}/documents', [PhysioCaseDocumentsController::class, 'store'])
                ->name('api.physio.patients.cases.documents.store');
            Route::delete('/patients/{patient}/cases/{case}/documents/{document}', [PhysioCaseDocumentsController::class, 'destroy'])
                ->name('api.physio.patients.cases.documents.destroy');

            Route::get('/patients/{patient}/cases/{case}/pain-map', [PhysioCasePainMapController::class, 'show'])
                ->name('api.physio.patients.cases.pain-map.show');
            Route::put('/patients/{patient}/cases/{case}/pain-map', [PhysioCasePainMapController::class, 'update'])
                ->name('api.physio.patients.cases.pain-map.update');

            Route::get('/patients/{patient}/medical-history', PhysioMedicalHistoryShowController::class)
                ->name('api.physio.patients.medical-history.show');
            Route::patch('/patients/{patient}/medical-history/sleep-pattern', PhysioMedicalHistorySleepController::class)
                ->name('api.physio.patients.medical-history.sleep');
            Route::post('/patients/{patient}/medical-history/{section}', [PhysioMedicalHistoryRecordsController::class, 'store'])
                ->whereIn('section', ['chronic', 'allergy', 'surgical', 'rehab', 'medications'])
                ->name('api.physio.patients.medical-history.store');
            Route::patch('/patients/{patient}/medical-history/{section}/{record}', [PhysioMedicalHistoryRecordsController::class, 'update'])
                ->whereIn('section', ['chronic', 'allergy', 'surgical', 'rehab', 'medications'])
                ->name('api.physio.patients.medical-history.update');
            Route::delete('/patients/{patient}/medical-history/{section}/{record}', [PhysioMedicalHistoryRecordsController::class, 'destroy'])
                ->whereIn('section', ['chronic', 'allergy', 'surgical', 'rehab', 'medications'])
                ->name('api.physio.patients.medical-history.destroy');

            Route::get('/templates/assignable', [PhysioCaseTemplatesController::class, 'picker'])
                ->name('api.physio.templates.assignable');
            Route::get('/patients/{patient}/cases/{case}/templates', [PhysioCaseTemplatesController::class, 'index'])
                ->name('api.physio.patients.cases.templates.index');
            Route::post('/patients/{patient}/cases/{case}/templates', [PhysioCaseTemplatesController::class, 'store'])
                ->name('api.physio.patients.cases.templates.store');
            Route::delete('/patients/{patient}/cases/{case}/templates/{entry}', [PhysioCaseTemplatesController::class, 'destroy'])
                ->name('api.physio.patients.cases.templates.destroy');
            Route::get('/form-entries/{entry}', [PhysioFormEntryFillController::class, 'show'])
                ->name('api.physio.form-entries.show');
            Route::put('/form-entries/{entry}/answers', [PhysioFormEntryFillController::class, 'save'])
                ->name('api.physio.form-entries.answers');

            Route::get('/patients/{patient}/cases/{case}/sessions/{session}/templates', [PhysioSessionTemplatesController::class, 'index'])
                ->name('api.physio.patients.cases.sessions.templates.index');
            Route::post('/patients/{patient}/cases/{case}/sessions/{session}/templates', [PhysioSessionTemplatesController::class, 'store'])
                ->name('api.physio.patients.cases.sessions.templates.store');
            Route::delete('/patients/{patient}/cases/{case}/sessions/{session}/templates/{entry}', [PhysioSessionTemplatesController::class, 'destroy'])
                ->name('api.physio.patients.cases.sessions.templates.destroy');

            Route::get('/exercises/session-picker', [PhysioSessionExercisesController::class, 'picker'])
                ->name('api.physio.exercises.session-picker');
            Route::get('/patients/{patient}/cases/{case}/sessions/{session}/exercises', [PhysioSessionExercisesController::class, 'index'])
                ->name('api.physio.patients.cases.sessions.exercises.index');
            Route::post('/patients/{patient}/cases/{case}/sessions/{session}/exercises', [PhysioSessionExercisesController::class, 'store'])
                ->name('api.physio.patients.cases.sessions.exercises.store');
            Route::delete('/patients/{patient}/cases/{case}/sessions/{session}/exercises/{assignment}', [PhysioSessionExercisesController::class, 'destroy'])
                ->name('api.physio.patients.cases.sessions.exercises.destroy');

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
            Route::post('/relationships/{patient}/approve-access', [PatientReportsAccessController::class, 'approve'])
                ->name('api.patient.relationships.approve');
            Route::post('/relationships/{patient}/decline-access', [PatientReportsAccessController::class, 'decline'])
                ->name('api.patient.relationships.decline');
            Route::post('/relationships/{patient}/dismiss-notice', [PatientReportsAccessController::class, 'dismissNotice'])
                ->name('api.patient.relationships.dismiss-notice');
            Route::get('/relationships/{patient}', PatientTherapistShowController::class)
                ->name('api.patient.relationships.show');
            Route::get('/cases/{case}', PatientCaseShowController::class)
                ->name('api.patient.cases.show');
            Route::get('/cases/{case}/sessions/{session}/exercises', PatientSessionExercisesController::class)
                ->name('api.patient.cases.sessions.exercises');
        });
});

