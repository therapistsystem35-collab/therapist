<?php

declare(strict_types=1);

use App\Core\Auth\Middleware\EnsureUserIsAdmin;
use App\Core\Auth\Middleware\EnsureUserIsPatient;
use App\Core\Auth\Middleware\EnsureUserIsPhysioTherapist;
use App\Core\Auth\Middleware\PanelRedirectToLogin;
use App\Http\Controllers\Exports\AdminExportController;
use App\Http\Controllers\Exports\AdminExportDownloadController;
use App\Http\Controllers\Exports\PatientExportController;
use App\Http\Controllers\Exports\PatientExportDownloadController;
use App\Http\Controllers\Exports\PatientReportViewController;
use App\Http\Controllers\Exports\PhysioExportController;
use App\Http\Controllers\Exports\PhysioExportDownloadController;
use App\Http\Controllers\Exports\TherapistExportDownloadController;
use App\Http\Controllers\Spa\SpaController;
use App\Http\Middleware\EnsureBookingEnabled;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController;

/**
 * Panel URLs, named {panel}.pages.*, {panel}.exports.*, and {panel}.auth.logout.
 * GET pages render the React app. PDF and export routes stay on their controllers.
 */
$panel = static function (string $id, string $roleMiddleware, callable $routes): void {
    Route::middleware([PanelRedirectToLogin::class.':'.$id, $roleMiddleware])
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

    Route::post('/exports/analytics', [AdminExportController::class, 'analytics'])->name('admin.exports.analytics');
    Route::post('/exports/patients', [AdminExportController::class, 'patients'])->name('admin.exports.patients');
    Route::post('/exports/contact-submissions', [AdminExportController::class, 'contactSubmissions'])->name('admin.exports.contact-submissions');
    Route::get('/exports/{exportRequest}/download', AdminExportDownloadController::class)->name('admin.exports.download');
    Route::get('/therapist-exports/{exportRequest}/download', TherapistExportDownloadController::class)->name('admin.therapist-exports.download');
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('admin.auth.logout');

    $page('/', 'admin.pages.');
    foreach ([
        'admins', 'ai-brief-limits', 'ai-usage', 'analytics', 'assessment-dictionary', 'billing', 'company-expenses',
        'contact-submissions', 'exercise-details', 'exercise-library-import', 'exercises',
        'leads', 'notifications', 'patient-detail', 'patients', 'plan-details', 'seeds',
        'settings', 'storage', 'subscription-plans', 'system-activity', 'system-errors',
        'templates', 'therapist-details', 'therapists', 'whatsapp-messages', 'whish-pay',
    ] as $slug) {
        $page('/'.$slug, 'admin.pages.'.$slug);
    }
    $page('/subscription-plans/view-mode', 'admin.pages.subscription-plans.view-mode');
    $page('/blog-posts', 'admin.pages.blog-posts');
    $page('/blog-posts/create', 'admin.pages.blog-posts.create');
    $page('/blog-posts/{record}/edit', 'admin.pages.blog-posts.edit');
    $page('/blog-categories', 'admin.pages.blog-categories');
    $page('/blog-categories/create', 'admin.pages.blog-categories.create');
    $page('/blog-categories/{record}/edit', 'admin.pages.blog-categories.edit');
    // Keep POST-only export URLs from matching the SPA fallback (GET must 405).
    Route::get('/{path}', SpaController::class)
        ->where('path', '^(?!exports(?:/|$)|therapist-exports(?:/|$)).*')
        ->defaults('panel', 'admin');
});

$panel('physio', EnsureUserIsPhysioTherapist::class, function () use ($spa): void {
    $page = $spa('physio');

    Route::post('/exports/analytics/pdf', [PhysioExportController::class, 'analyticsPdf'])->name('physio.exports.analytics.pdf');
    Route::post('/exports/analytics/xlsx', [PhysioExportController::class, 'analyticsXlsx'])->name('physio.exports.analytics.xlsx');
    Route::post('/exports/unbooked-patients', [PhysioExportController::class, 'unbookedPatients'])->name('physio.exports.unbooked-patients');
    Route::post('/exports/patient-record', [PhysioExportController::class, 'patientRecord'])->name('physio.exports.patient-record');
    Route::post('/exports/case-report', [PhysioExportController::class, 'caseReport'])->name('physio.exports.case-report');
    Route::post('/exports/icf-chart', [PhysioExportController::class, 'icfChart'])->name('physio.exports.icf-chart');
    Route::post('/exports/exercise-program', [PhysioExportController::class, 'exerciseProgram'])->name('physio.exports.exercise-program');
    Route::post('/exports/income-statement', [PhysioExportController::class, 'incomeStatement'])->name('physio.exports.income-statement');
    Route::post('/exports/appointments/day', [PhysioExportController::class, 'appointmentsDay'])->name('physio.exports.appointments.day');
    Route::post('/exports/appointments/week', [PhysioExportController::class, 'appointmentsWeek'])->name('physio.exports.appointments.week');
    Route::post('/exports/appointments/month', [PhysioExportController::class, 'appointmentsMonth'])->name('physio.exports.appointments.month');
    Route::get('/physio-exports/{exportRequest}/download', PhysioExportDownloadController::class)->name('physio.exports.download');
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('physio.auth.logout');

    $page('/', 'physio.pages.');
    foreach ([
        'analysis', 'appointments', 'exercises', 'income-statement', 'library', 'notifications',
        'patients', 'settings', 'subscription', 'templates',
    ] as $slug) {
        $page('/'.$slug, 'physio.pages.'.$slug);
    }
    $page('/exercises/details', 'physio.pages.exercises.details');
    $page('/patients/appointments', 'physio.pages.patients.appointments');
    $page('/patients/case', 'physio.pages.patients.case');
    $page('/patients/case-documents', 'physio.pages.patients.case-documents');
    $page('/patients/cases', 'physio.pages.patients.cases');
    $page('/patients/medical-history', 'physio.pages.patients.medical-history');
    $page('/patients/profile', 'physio.pages.patients.profile');
    $page('/patients/session', 'physio.pages.patients.session');
    $page('/patients/subjective-info', 'physio.pages.patients.subjective-info');
    $page('/templates/create', 'physio.pages.templates.create');
    // Keep POST-only export URLs from matching the SPA fallback (GET must 405).
    Route::get('/{path}', SpaController::class)
        ->where('path', '^(?!exports(?:/|$)|physio-exports(?:/|$)).*')
        ->defaults('panel', 'physio');
});

$panel('patient', EnsureUserIsPatient::class, function () use ($spa): void {
    $page = $spa('patient');

    Route::middleware('throttle:pdf-exports')->group(function (): void {
        Route::get('/view/case/{injuryId}', [PatientReportViewController::class, 'caseReport'])->name('patient.report.case.view');
        Route::get('/view/session/{sessionId}', [PatientReportViewController::class, 'sessionReport'])->name('patient.report.session.view');

        Route::get('/exports/case/{injuryId}', [PatientExportController::class, 'caseReport'])->name('patient.exports.case');
        Route::get('/exports/session/{sessionId}', [PatientExportController::class, 'sessionReport'])->name('patient.exports.session');
        Route::get('/exports/{exportRequest}/download', PatientExportDownloadController::class)->name('patient.exports.download');
    });

    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('patient.auth.logout');

    $page('/', 'patient.home');
    $page('/profile', 'patient.pages.profile');
    $page('/notifications', 'patient.pages.notifications');
    $page('/care', 'patient.pages.care');
    foreach (['visits', 'online-booking'] as $path) {
        Route::get('/'.$path, SpaController::class)
            ->middleware(EnsureBookingEnabled::class)
            ->defaults('panel', 'patient')
            ->name('patient.pages.'.$path);
    }
    Route::get('/book-appointment', SpaController::class)
        ->middleware(EnsureBookingEnabled::class)
        ->defaults('panel', 'patient')
        ->name('patient.pages.book-appointment');
    $page('/therapist/{encryptedPatientId}', 'patient.pages.therapist.{encryptedPatientId}');
    $page('/case/{encryptedInjuryId}', 'patient.pages.case.{encryptedInjuryId}');
    // Export + download routes are registered above; do not SPA-catch those prefixes.
    Route::get('/{path}', SpaController::class)
        ->where('path', '^(?!exports(?:/|$)|view(?:/|$)).*')
        ->defaults('panel', 'patient');
});
