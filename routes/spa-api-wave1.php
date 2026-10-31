<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Wave 1 SPA gaps — locations, reminders, devices, categories, pin/link,
| subscription history, patient portal settings, admin detail
|--------------------------------------------------------------------------
*/

use App\Core\Auth\Middleware\EnsureUserIsAdmin;
use App\Core\Auth\Middleware\EnsureUserIsPatient;
use App\Core\Auth\Middleware\EnsureUserIsPhysioTherapist;
use App\Http\Controllers\Api\Admin\AdminPatientDetailController;
use App\Http\Controllers\Api\Admin\AdminTherapistDetailController;
use App\Http\Controllers\Api\Me\MeDeviceSessionsController;
use App\Http\Controllers\Api\Patient\PatientPortalSettingsController;
use App\Http\Controllers\Api\Physio\PhysioPatientLinkController;
use App\Http\Controllers\Api\Physio\PhysioPatientPinController;
use App\Http\Controllers\Api\Physio\PhysioPracticeSettingsController;
use App\Http\Controllers\Api\Physio\PhysioSettingsLocationsController;
use App\Http\Controllers\Api\Physio\PhysioSubscriptionHistoryController;
use App\Http\Controllers\Api\Physio\PhysioTransactionCategoriesController;
use Illuminate\Support\Facades\Route;

Route::prefix('api')->middleware(['auth', 'throttle:api'])->group(function (): void {
    Route::get('/me/devices', [MeDeviceSessionsController::class, 'index'])
        ->name('api.me.devices.index');
    Route::delete('/me/devices/{device}', [MeDeviceSessionsController::class, 'destroy'])
        ->whereNumber('device')
        ->name('api.me.devices.destroy');

    Route::middleware([EnsureUserIsPhysioTherapist::class])
        ->prefix('physio')
        ->group(function (): void {
            Route::patch('/settings/reminders', [PhysioPracticeSettingsController::class, 'updateReminders'])
                ->name('api.physio.settings.reminders');

            Route::get('/settings/locations', [PhysioSettingsLocationsController::class, 'index'])
                ->name('api.physio.settings.locations.index');
            Route::post('/settings/locations', [PhysioSettingsLocationsController::class, 'store'])
                ->name('api.physio.settings.locations.store');
            Route::patch('/settings/locations/{location}', [PhysioSettingsLocationsController::class, 'update'])
                ->name('api.physio.settings.locations.update');
            Route::delete('/settings/locations/{location}', [PhysioSettingsLocationsController::class, 'destroy'])
                ->name('api.physio.settings.locations.destroy');
            Route::post('/settings/locations/{location}/default', [PhysioSettingsLocationsController::class, 'setDefault'])
                ->name('api.physio.settings.locations.default');

            Route::get('/transaction-categories', [PhysioTransactionCategoriesController::class, 'index'])
                ->name('api.physio.transaction-categories.index');
            Route::post('/transaction-categories', [PhysioTransactionCategoriesController::class, 'store'])
                ->name('api.physio.transaction-categories.store');
            Route::patch('/transaction-categories/{category}', [PhysioTransactionCategoriesController::class, 'update'])
                ->name('api.physio.transaction-categories.update');
            Route::delete('/transaction-categories/{category}', [PhysioTransactionCategoriesController::class, 'destroy'])
                ->name('api.physio.transaction-categories.destroy');

            Route::get('/subscription/history', PhysioSubscriptionHistoryController::class)
                ->name('api.physio.subscription.history');

            Route::post('/patients/{patient}/pin', [PhysioPatientPinController::class, 'pin'])
                ->name('api.physio.patients.pin');
            Route::delete('/patients/{patient}/pin', [PhysioPatientPinController::class, 'unpin'])
                ->name('api.physio.patients.unpin');
            Route::post('/patients/pins/reorder', [PhysioPatientPinController::class, 'reorder'])
                ->name('api.physio.patients.pins.reorder');

            Route::post('/patients/link/search', [PhysioPatientLinkController::class, 'search'])
                ->name('api.physio.patients.link.search');
            Route::post('/patients/link', [PhysioPatientLinkController::class, 'link'])
                ->name('api.physio.patients.link');
        });

    Route::middleware([EnsureUserIsPatient::class])
        ->prefix('patient')
        ->group(function (): void {
            Route::get('/settings/portal', [PatientPortalSettingsController::class, 'show'])
                ->name('api.patient.settings.portal');
            Route::post('/settings/guardian-transfer', [PatientPortalSettingsController::class, 'transferGuardian'])
                ->name('api.patient.settings.guardian-transfer');
            Route::patch('/settings/reminders', [PatientPortalSettingsController::class, 'updateReminders'])
                ->name('api.patient.settings.reminders');
        });

    Route::middleware([EnsureUserIsAdmin::class])
        ->prefix('admin')
        ->group(function (): void {
            Route::get('/therapists/{therapist}', [AdminTherapistDetailController::class, 'show'])
                ->name('api.admin.therapists.show');
            Route::patch('/therapists/{therapist}', [AdminTherapistDetailController::class, 'update'])
                ->name('api.admin.therapists.update');
            Route::post('/therapists/{therapist}/status', [AdminTherapistDetailController::class, 'toggleStatus'])
                ->name('api.admin.therapists.status');
            Route::delete('/therapists/{therapist}', [AdminTherapistDetailController::class, 'destroy'])
                ->name('api.admin.therapists.destroy');

            Route::get('/patients/{patient}', [AdminPatientDetailController::class, 'show'])
                ->name('api.admin.patients.show');
            Route::patch('/patients/{patient}', [AdminPatientDetailController::class, 'update'])
                ->name('api.admin.patients.update');
            Route::post('/patients/{patient}/unlink', [AdminPatientDetailController::class, 'unlink'])
                ->name('api.admin.patients.unlink');
            Route::delete('/patients/{patient}', [AdminPatientDetailController::class, 'destroy'])
                ->name('api.admin.patients.destroy');
        });
});
