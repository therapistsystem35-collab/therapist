<?php

use App\Core\Auth\Middleware\EnsureUserIsPhysioTherapist;
use App\Http\Controllers\Physio\ExerciseLibraryJsonController;
use Illuminate\Support\Facades\Route;

// Auth-first: root must redirect to login (no public pages).
Route::get('/', function () {
    return redirect('/login');
})->name('home');

Route::middleware(['web', 'auth', EnsureUserIsPhysioTherapist::class])
    ->prefix('physio-api')
    ->group(function (): void {
        Route::get('/exercises', ExerciseLibraryJsonController::class)->name('physio.api.exercises');
    });
