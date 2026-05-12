<?php

declare(strict_types=1);

use App\Core\Auth\Middleware\EnsureUserIsPhysioTherapist;
use App\Core\Auth\Middleware\FilamentRedirectToLogin;
use App\Livewire\Physio\PhysioCaseDetail;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Http\Middleware\SetUpPanel;
use Illuminate\Support\Facades\Route;

Route::middleware([
    'web',
    DisableBladeIconComponents::class,
    DispatchServingFilamentEvent::class,
    SetUpPanel::class.':physio',
    FilamentRedirectToLogin::class,
    EnsureUserIsPhysioTherapist::class,
])
    ->prefix('physio-dashboard')
    ->group(function (): void {
        Route::get('/patients/case', PhysioCaseDetail::class)->name('physio.patients.case');
    });
