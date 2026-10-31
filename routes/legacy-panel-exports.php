<?php

declare(strict_types=1);

/**
 * Former Filament panel authenticated export/PDF routes.
 * Kept on the same URL paths so queued downloads and patient PDF links keep working
 * after the Phase 5 panel wipe.
 */

use App\Core\Auth\Middleware\EnsureUserIsAdmin;
use App\Core\Auth\Middleware\EnsureUserIsPatient;
use App\Core\Auth\Middleware\EnsureUserIsPhysioTherapist;
use App\Core\Support\EncryptedId;
use App\Domains\PatientPortal\Services\PatientReportViewService;
use App\Http\Controllers\Exports\AdminExportController;
use App\Http\Controllers\Exports\AdminExportDownloadController;
use App\Http\Controllers\Exports\PatientExportController;
use App\Http\Controllers\Exports\PatientExportDownloadController;
use App\Http\Controllers\Exports\PhysioExportController;
use App\Http\Controllers\Exports\PhysioExportDownloadController;
use App\Http\Controllers\Exports\TherapistExportDownloadController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', EnsureUserIsAdmin::class])->prefix('admin-dashboard')->group(function (): void {
    Route::post('/exports/analytics', [AdminExportController::class, 'analytics'])
        ->name('exports.admin.analytics');
    Route::post('/exports/patients', [AdminExportController::class, 'patients'])
        ->name('exports.admin.patients');
    Route::post('/exports/contact-submissions', [AdminExportController::class, 'contactSubmissions'])
        ->name('exports.admin.contact-submissions');
    Route::get('/exports/{exportRequest}/download', AdminExportDownloadController::class)
        ->name('exports.admin.download');
    Route::get('/therapist-exports/{exportRequest}/download', TherapistExportDownloadController::class)
        ->name('exports.admin.therapist-download');
});

Route::middleware(['web', 'auth', EnsureUserIsPhysioTherapist::class])->prefix('physio-dashboard')->group(function (): void {
    Route::post('/exports/analytics/pdf', [PhysioExportController::class, 'analyticsPdf'])
        ->name('exports.physio.analytics.pdf');
    Route::post('/exports/analytics/xlsx', [PhysioExportController::class, 'analyticsXlsx'])
        ->name('exports.physio.analytics.xlsx');
    Route::post('/exports/unbooked-patients', [PhysioExportController::class, 'unbookedPatients'])
        ->name('exports.physio.unbooked-patients');
    Route::post('/exports/patient-record', [PhysioExportController::class, 'patientRecord'])
        ->name('exports.physio.patient-record');
    Route::post('/exports/case-report', [PhysioExportController::class, 'caseReport'])
        ->name('exports.physio.case-report');
    Route::post('/exports/income-statement', [PhysioExportController::class, 'incomeStatement'])
        ->name('exports.physio.income-statement');
    Route::post('/exports/appointments/day', [PhysioExportController::class, 'appointmentsDay'])
        ->name('exports.physio.appointments.day');
    Route::post('/exports/appointments/week', [PhysioExportController::class, 'appointmentsWeek'])
        ->name('exports.physio.appointments.week');
    Route::post('/exports/appointments/month', [PhysioExportController::class, 'appointmentsMonth'])
        ->name('exports.physio.appointments.month');
    Route::get('/physio-exports/{exportRequest}/download', PhysioExportDownloadController::class)
        ->name('exports.physio.download');
});

Route::middleware(['web', 'auth', EnsureUserIsPatient::class, 'throttle:pdf-exports'])->prefix('patient-dashboard')->group(function (): void {
    Route::get('/view/case/{injuryId}', function (string $injuryId) {
        $decodedInjuryId = EncryptedId::decode($injuryId);

        $result = app(PatientReportViewService::class)
            ->getCaseReportForViewing($decodedInjuryId, (int) auth()->id());

        return response($result['pdf']->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$result['filename'].'"',
        ]);
    })->name('exports.patient.report.case.view');

    Route::get('/view/session/{sessionId}', function (string $sessionId) {
        $decodedSessionId = EncryptedId::decode($sessionId);

        $result = app(PatientReportViewService::class)
            ->getSessionReportForViewing($decodedSessionId, (int) auth()->id());

        return response($result['pdf']->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$result['filename'].'"',
        ]);
    })->name('exports.patient.report.session.view');

    Route::get('/exports/case/{injuryId}', [PatientExportController::class, 'caseReport'])
        ->name('exports.patient.case');
    Route::get('/exports/session/{sessionId}', [PatientExportController::class, 'sessionReport'])
        ->name('exports.patient.session');
    Route::get('/exports/{exportRequest}/download', PatientExportDownloadController::class)
        ->name('exports.patient.download');
});
