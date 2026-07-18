<?php

return [
    App\Providers\AppServiceProvider::class,
    App\Providers\LogBullServiceProvider::class,
    App\Providers\PatientServiceProvider::class,
    App\Providers\PatientPortalServiceProvider::class,
    App\Providers\StorageServiceProvider::class,
    App\Providers\InjuryServiceProvider::class,
    App\Providers\SessionServiceProvider::class,
    App\Providers\TemplateServiceProvider::class,
    App\Providers\AppointmentServiceProvider::class,
    App\Providers\AnalyticsServiceProvider::class,
    App\Providers\AdminAnalyticsServiceProvider::class,
    App\Providers\FinanceServiceProvider::class,
    App\Domains\Notifications\Providers\NotificationServiceProvider::class,
    App\Providers\Filament\AdminPanelProvider::class,
    App\Providers\Filament\PhysioPanelProvider::class,
    App\Providers\Filament\PatientPanelProvider::class,
    App\Providers\Filament\PublicPanelProvider::class,
    App\Providers\FortifyServiceProvider::class,
    App\Providers\VoltServiceProvider::class,
    App\Domains\Automation\AutomationServiceProvider::class,
];
