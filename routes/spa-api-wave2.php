<?php

declare(strict_types=1);

use App\Core\Auth\Middleware\EnsureUserIsPhysioTherapist;
use App\Http\Controllers\Api\Physio\PhysioCaseAgentBriefController;
use App\Http\Controllers\Api\Physio\PhysioExerciseLibraryController;
use App\Http\Controllers\Api\Physio\PhysioPatientProfileController;
use App\Http\Controllers\Api\Physio\PhysioTemplatesLibraryController;
use Illuminate\Support\Facades\Route;

Route::prefix('api')->middleware(['auth', 'throttle:api'])->group(function (): void {
    Route::middleware([EnsureUserIsPhysioTherapist::class])
        ->prefix('physio')
        ->group(function (): void {
            Route::get('/exercises', [PhysioExerciseLibraryController::class, 'index'])
                ->name('api.physio.exercises.index');
            Route::post('/exercises/{exercise}/pin', [PhysioExerciseLibraryController::class, 'pin'])
                ->name('api.physio.exercises.pin');
            Route::delete('/exercises/{exercise}/pin', [PhysioExerciseLibraryController::class, 'unpin'])
                ->name('api.physio.exercises.unpin');

            Route::get('/templates', [PhysioTemplatesLibraryController::class, 'index'])
                ->name('api.physio.templates.index');

            Route::get('/patients/{patient}/profile', [PhysioPatientProfileController::class, 'show'])
                ->name('api.physio.patients.profile.show');
            Route::patch('/patients/{patient}/profile', [PhysioPatientProfileController::class, 'update'])
                ->name('api.physio.patients.profile.update');

            Route::get('/patients/{patient}/cases/{case}/agent-brief', [PhysioCaseAgentBriefController::class, 'show'])
                ->name('api.physio.cases.agent-brief.show');
            Route::post('/patients/{patient}/cases/{case}/agent-brief', [PhysioCaseAgentBriefController::class, 'queue'])
                ->name('api.physio.cases.agent-brief.queue');
        });
});
