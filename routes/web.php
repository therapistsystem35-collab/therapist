<?php

use App\Core\Auth\Middleware\EnsureUserIsPhysioTherapist;
use App\Http\Controllers\Auth\ActivateAccountController;
use App\Http\Controllers\Physio\ExerciseLibraryJsonController;
use Illuminate\Support\Facades\Route;

// Auth-first: root must redirect to login (no public pages).
Route::get('/', function () {
    return redirect('/login');
})->name('home');

Route::middleware('web')->group(function (): void {
    Route::get('/activate/{token}', [ActivateAccountController::class, 'show'])
        ->where('token', '[A-Za-z0-9]+')
        ->name('activate.show');

    Route::post('/activate/{token}', [ActivateAccountController::class, 'store'])
        ->where('token', '[A-Za-z0-9]+')
        ->name('activate.store');
});

Route::middleware(['web', 'auth', EnsureUserIsPhysioTherapist::class])
    ->prefix('physio-api')
    ->group(function (): void {
        Route::get('/exercises', ExerciseLibraryJsonController::class)->name('physio.api.exercises');
    });
