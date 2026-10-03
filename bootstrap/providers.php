<?php

return [
    App\Providers\AppServiceProvider::class,
    App\Domains\Users\Providers\UsersServiceProvider::class,
    App\Domains\Patients\Providers\PatientsServiceProvider::class,
    App\Domains\Therapists\Providers\TherapistsServiceProvider::class,
    App\Domains\Injuries\Providers\InjuriesServiceProvider::class,
    App\Domains\Appointments\Providers\AppointmentsServiceProvider::class,
    App\Domains\Subscriptions\Providers\SubscriptionsServiceProvider::class,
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
];
