<?php

use App\Domains\Appointments\Providers\AppointmentsServiceProvider;
use App\Domains\Automation\AutomationServiceProvider;
use App\Domains\Booking\BookingServiceProvider;
use App\Domains\Injuries\Providers\InjuriesServiceProvider;
use App\Domains\Notifications\Providers\NotificationServiceProvider;
use App\Domains\Patients\Providers\PatientsServiceProvider;
use App\Domains\Settings\Providers\SettingsServiceProvider;
use App\Domains\Subscriptions\Providers\SubscriptionsServiceProvider;
use App\Domains\Therapists\Providers\TherapistsServiceProvider;
use App\Domains\Users\Providers\UsersServiceProvider;
use App\Providers\AnalyticsServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\BackupServiceProvider;
use App\Providers\BlogServiceProvider;
use App\Providers\ExercisesServiceProvider;
use App\Providers\FortifyServiceProvider;
use App\Providers\PublicIntakeServiceProvider;
use App\Providers\TypeScriptTransformerServiceProvider;

return [
    AppServiceProvider::class,
    UsersServiceProvider::class,
    PatientsServiceProvider::class,
    TherapistsServiceProvider::class,
    InjuriesServiceProvider::class,
    AppointmentsServiceProvider::class,
    SettingsServiceProvider::class,
    SubscriptionsServiceProvider::class,
    BackupServiceProvider::class,
    AnalyticsServiceProvider::class,
    PublicIntakeServiceProvider::class,
    BlogServiceProvider::class,
    ExercisesServiceProvider::class,
    NotificationServiceProvider::class,
    FortifyServiceProvider::class,
    AutomationServiceProvider::class,
    BookingServiceProvider::class,
    TypeScriptTransformerServiceProvider::class,
];
