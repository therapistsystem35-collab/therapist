<?php

return [
    App\Providers\AppServiceProvider::class,
    App\Domains\Users\Providers\UsersServiceProvider::class,
    App\Domains\Patients\Providers\PatientsServiceProvider::class,
    App\Domains\Therapists\Providers\TherapistsServiceProvider::class,
    App\Domains\Injuries\Providers\InjuriesServiceProvider::class,
    App\Domains\Appointments\Providers\AppointmentsServiceProvider::class,
    App\Domains\Settings\Providers\SettingsServiceProvider::class,
    App\Domains\Subscriptions\Providers\SubscriptionsServiceProvider::class,
    App\Providers\BackupServiceProvider::class,
    App\Providers\AnalyticsServiceProvider::class,
    App\Providers\PublicIntakeServiceProvider::class,
    App\Providers\BlogServiceProvider::class,
    App\Providers\ExercisesServiceProvider::class,
    App\Domains\Notifications\Providers\NotificationServiceProvider::class,
    App\Providers\FortifyServiceProvider::class,
    App\Domains\Automation\AutomationServiceProvider::class,
    App\Domains\Booking\BookingServiceProvider::class,
    App\Providers\TypeScriptTransformerServiceProvider::class,
];
