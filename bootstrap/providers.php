<?php

return [
    App\Providers\AppServiceProvider::class,
    App\Providers\FilamentLivewireServiceProvider::class,
    App\Providers\BackupServiceProvider::class,
    App\Providers\AnalyticsServiceProvider::class,
    App\Providers\PublicIntakeServiceProvider::class,
    App\Providers\CompanyExpensesServiceProvider::class,
    App\Providers\ExercisesServiceProvider::class,
    App\Domains\Notifications\Providers\NotificationServiceProvider::class,
    App\Providers\Filament\AdminPanelProvider::class,
    App\Providers\Filament\PhysioPanelProvider::class,
    App\Providers\Filament\PatientPanelProvider::class,
    App\Providers\Filament\PublicPanelProvider::class,
    App\Providers\FortifyServiceProvider::class,
    App\Domains\Automation\AutomationServiceProvider::class,
    App\Domains\Booking\BookingServiceProvider::class,
];
