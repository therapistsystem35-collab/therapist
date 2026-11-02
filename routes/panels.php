<?php

declare(strict_types=1);

use App\Core\Auth\Middleware\EnsureUserIsAdmin;
use App\Core\Auth\Middleware\EnsureUserIsPatient;
use App\Core\Auth\Middleware\EnsureUserIsPhysioTherapist;
use App\Core\Auth\Middleware\FilamentRedirectToLogin;
use App\Core\Support\EncryptedId;
use App\Domains\PatientPortal\Services\PatientReportViewService;
use App\Http\Controllers\Exports\AdminExportController;
use App\Http\Controllers\Exports\AdminExportDownloadController;
use App\Http\Controllers\Exports\PatientExportController;
use App\Http\Controllers\Exports\PhysioExportController;
use App\Http\Controllers\Exports\PhysioExportDownloadController;
use App\Http\Controllers\Exports\TherapistExportDownloadController;
use App\Http\Controllers\Spa\SpaController;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController;

/**
 * Panel URLs that used to be registered by the Filament panel providers.
 * Names stay filament.* so export jobs, booking mail, and security headers keep working.
 * GET pages render the React app. PDF and export routes stay on their controllers.
 */

$panel = static function (string $id, string $roleMiddleware, callable $routes): void {
    Route::middleware([FilamentRedirectToLogin::class.':'.$id, $roleMiddleware])
        ->prefix($id.'-dashboard')
        ->group($routes);
};

$spa = static function (string $panel): Closure {
    return static function (string $uri, string $name) use ($panel): void {
        Route::get($uri, SpaController::class)
            ->defaults('panel', $panel)
            ->name($name);
    };
};

$panel('admin', EnsureUserIsAdmin::class, function () use ($spa): void {
    $page = $spa('admin');

    Route::post('/exports/analytics', [AdminExportController::class, 'analytics'])->name('filament.admin.exports.analytics');
    Route::post('/exports/patients', [AdminExportController::class, 'patients'])->name('filament.admin.exports.patients');
    Route::post('/exports/contact-submissions', [AdminExportController::class, 'contactSubmissions'])->name('filament.admin.exports.contact-submissions');
    Route::get('/exports/{exportRequest}/download', AdminExportDownloadController::class)->name('filament.admin.exports.download');
    Route::get('/therapist-exports/{exportRequest}/download', TherapistExportDownloadController::class)->name('filament.admin.therapist-exports.download');
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('filament.admin.auth.logout');

    $page('/', 'filament.admin.pages.');
    foreach ([
        'admins', 'ai-brief-limits', 'ai-usage', 'analytics', 'billing', 'company-expenses',
        'contact-submissions', 'exercise-details', 'exercise-library-import', 'exercises',
        'leads', 'notifications', 'patient-detail', 'patients', 'plan-details', 'seeds',
        'settings', 'storage', 'subscription-plans', 'system-activity', 'system-errors',
        'templates', 'therapist-details', 'therapists', 'whish-pay',
    ] as $slug) {
        $page('/'.$slug, 'filament.admin.pages.'.$slug);
    }
    $page('/subscription-plans/view-mode', 'filament.admin.pages.subscription-plans.view-mode');
    $page('/blog-posts', 'filament.admin.resources.blog-posts.index');
    $page('/blog-posts/create', 'filament.admin.resources.blog-posts.create');
    $page('/blog-posts/{record}/edit', 'filament.admin.resources.blog-posts.edit');
    $page('/blog-categories', 'filament.admin.resources.blog-categories.index');
    $page('/blog-categories/create', 'filament.admin.resources.blog-categories.create');
    $page('/blog-categories/{record}/edit', 'filament.admin.resources.blog-categories.edit');
    // Keep POST-only export URLs from matching the SPA fallback (GET must 405).
    Route::get('/{path}', SpaController::class)
        ->where('path', '^(?!exports(?:/|$)|therapist-exports(?:/|$)).*')
        ->defaults('panel', 'admin');
});

$panel('physio', EnsureUserIsPhysioTherapist::class, function () use ($spa): void {
    $page = $spa('physio');

    Route::post('/exports/analytics/pdf', [PhysioExportController::class, 'analyticsPdf'])->name('filament.physio.exports.analytics.pdf');
    Route::post('/exports/analytics/xlsx', [PhysioExportController::class, 'analyticsXlsx'])->name('filament.physio.exports.analytics.xlsx');
    Route::post('/exports/unbooked-patients', [PhysioExportController::class, 'unbookedPatients'])->name('filament.physio.exports.unbooked-patients');
    Route::post('/exports/patient-record', [PhysioExportController::class, 'patientRecord'])->name('filament.physio.exports.patient-record');
    Route::post('/exports/case-report', [PhysioExportController::class, 'caseReport'])->name('filament.physio.exports.case-report');
    Route::post('/exports/income-statement', [PhysioExportController::class, 'incomeStatement'])->name('filament.physio.exports.income-statement');
    Route::post('/exports/appointments/day', [PhysioExportController::class, 'appointmentsDay'])->name('filament.physio.exports.appointments.day');
    Route::post('/exports/appointments/week', [PhysioExportController::class, 'appointmentsWeek'])->name('filament.physio.exports.appointments.week');
    Route::post('/exports/appointments/month', [PhysioExportController::class, 'appointmentsMonth'])->name('filament.physio.exports.appointments.month');
    Route::get('/physio-exports/{exportRequest}/download', PhysioExportDownloadController::class)->name('filament.physio.exports.download');
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('filament.physio.auth.logout');

    $page('/', 'filament.physio.pages.');
    foreach ([
        'analysis', 'appointments', 'exercises', 'income-statement', 'notifications',
        'patients', 'settings', 'subscription', 'templates',
    ] as $slug) {
        $page('/'.$slug, 'filament.physio.pages.'.$slug);
    }
    $page('/exercises/details', 'filament.physio.pages.exercises.details');
    $page('/patients/appointments', 'filament.physio.pages.patients.appointments');
    $page('/patients/case', 'filament.physio.pages.patients.case');
    $page('/patients/case-documents', 'filament.physio.pages.patients.case-documents');
    $page('/patients/cases', 'filament.physio.pages.patients.cases');
    $page('/patients/medical-history', 'filament.physio.pages.patients.medical-history');
    $page('/patients/profile', 'filament.physio.pages.patients.profile');
    $page('/patients/session', 'filament.physio.pages.patients.session');
    $page('/patients/subjective-info', 'filament.physio.pages.patients.subjective-info');
    $page('/templates/create', 'filament.physio.pages.templates.create');
    // Keep POST-only export URLs from matching the SPA fallback (GET must 405).
    Route::get('/{path}', SpaController::class)
        ->where('path', '^(?!exports(?:/|$)|physio-exports(?:/|$)).*')
        ->defaults('panel', 'physio');
});

$panel('patient', EnsureUserIsPatient::class, function () use ($spa): void {
    $page = $spa('patient');

    Route::middleware('throttle:pdf-exports')->group(function (): void {
        Route::get('/view/case/{injuryId}', function (string $injuryId) {
            $result = app(PatientReportViewService::class)
                ->getCaseReportForViewing(EncryptedId::decode($injuryId), (int) auth()->id());

            return response($result['pdf']->output(), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$result['filename'].'"',
            ]);
        })->name('filament.patient.report.case.view');

        Route::get('/view/session/{sessionId}', function (string $sessionId) {
            $result = app(PatientReportViewService::class)
                ->getSessionReportForViewing(EncryptedId::decode($sessionId), (int) auth()->id());

            return response($result['pdf']->output(), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$result['filename'].'"',
            ]);
        })->name('filament.patient.report.session.view');

        Route::get('/exports/case/{injuryId}', [PatientExportController::class, 'caseReport'])->name('filament.patient.exports.case');
        Route::get('/exports/session/{sessionId}', [PatientExportController::class, 'sessionReport'])->name('filament.patient.exports.session');
        Route::get('/exports/{exportRequest}/download', \App\Http\Controllers\Exports\PatientExportDownloadController::class)->name('filament.patient.exports.download');
    });

    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('filament.patient.auth.logout');

    $page('/', 'filament.patient.home');
    $page('/profile', 'filament.patient.pages.profile');
    $page('/notifications', 'filament.patient.pages.notifications');
    $page('/book-appointment', 'filament.patient.pages.book-appointment');
    $page('/therapist/{encryptedPatientId}', 'filament.patient.pages.therapist.{encryptedPatientId}');
    $page('/case/{encryptedInjuryId}', 'filament.patient.pages.case.{encryptedInjuryId}');
    // Export + download routes are registered above; do not SPA-catch those prefixes.
    Route::get('/{path}', SpaController::class)
        ->where('path', '^(?!exports(?:/|$)|view(?:/|$)).*')
        ->defaults('panel', 'patient');
});
