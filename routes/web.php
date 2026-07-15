<?php

use App\Core\Auth\Middleware\EnsureUserIsPhysioTherapist;
use App\Http\Controllers\Auth\ActivateAccountController;
use App\Http\Controllers\CspViolationReportController;
use App\Http\Controllers\DownloadExportController;
use App\Core\Auth\Http\Controllers\ResetPasswordController;
use App\Http\Controllers\Auth\PasswordRecoveryController;
use App\Http\Controllers\Physio\ExerciseLibraryJsonController;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Http\Controllers\NewPasswordController;

// Auth-first: root must redirect to login (no public pages).
Route::get('/', function () {
    return redirect('/login');
})->name('home');

Route::post('/csp-violation-report', CspViolationReportController::class)
    ->name('csp.violation-report');

Route::middleware(['web', 'auth'])->group(function (): void {
    Route::get('/exports/{uuid}/download', DownloadExportController::class)
        ->whereUuid('uuid')
        ->name('exports.download');
});

Route::middleware('web')->group(function (): void {
    Route::get('/activate/{token}', [ActivateAccountController::class, 'show'])
        ->where('token', '[A-Za-z0-9]+')
        ->name('activate.show');

    Route::post('/activate/{token}', [ActivateAccountController::class, 'store'])
        ->where('token', '[A-Za-z0-9]+')
        ->name('activate.store');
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
            ->middleware('throttle:60,1')
            ->name('physio.api.exercises');
    });
