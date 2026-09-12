<?php

declare(strict_types=1);

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Analysis;
use App\Filament\Physio\Pages\Appointments;
use App\Filament\Physio\Pages\Dashboard;
use App\Filament\Physio\Pages\Exercises;
use App\Filament\Physio\Pages\Finance\IncomeStatement;
use App\Filament\Physio\Pages\Notifications;
use App\Filament\Physio\Pages\PatientsList;
use App\Filament\Physio\Pages\Settings;
use App\Filament\Physio\Pages\Subscription;
use App\Filament\Physio\Pages\TemplatesList;
use App\Filament\Physio\Templates\EditTemplate;
use App\Filament\Physio\Templates\TemplateDetails;
use Illuminate\Support\Carbon;

/**
 * @param  class-string  $pageClass
 * @return array{canAccess: bool, shouldRegisterNavigation: bool}
 */
function pageAccessSnapshot(string $pageClass): array
{
    return [
        'canAccess' => $pageClass::canAccess(),
        'shouldRegisterNavigation' => $pageClass::shouldRegisterNavigation(),
    ];
}

function traitPageTherapist(Carbon $endsAt): User
{
    $user = User::factory()->therapist()->create(['is_active' => true]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => $endsAt,
    ]);

    test()->actingAs($user->fresh(['therapistProfile']));

    return $user;
}

dataset('physio trait pages locked out', [
    'Dashboard' => [Dashboard::class],
    'PatientsList' => [PatientsList::class],
    'Appointments' => [Appointments::class],
    'Exercises' => [Exercises::class],
    'TemplatesList' => [TemplatesList::class],
    'Analysis' => [Analysis::class],
    'IncomeStatement' => [IncomeStatement::class],
    'Notifications' => [Notifications::class],
]);

dataset('physio hidden subscription-gated pages', [
    'EditTemplate' => [EditTemplate::class],
    'TemplateDetails' => [TemplateDetails::class],
]);

it('allows trait pages normally during post-expiry grace', function (string $pageClass): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    traitPageTherapist(now()->subDay());

    expect(pageAccessSnapshot($pageClass))->toBe([
        'canAccess' => true,
        'shouldRegisterNavigation' => true,
    ]);

    Carbon::setTestNow();
})->with('physio trait pages locked out');

it('denies trait pages when hard-locked except Settings', function (string $pageClass): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    traitPageTherapist(now()->subDays(5));

    expect(pageAccessSnapshot($pageClass))->toBe([
        'canAccess' => false,
        'shouldRegisterNavigation' => false,
    ]);

    Carbon::setTestNow();
})->with('physio trait pages locked out');

it('allows hidden subscription-gated pages during post-expiry grace without nav registration', function (string $pageClass): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    traitPageTherapist(now()->subDay());

    expect(pageAccessSnapshot($pageClass))->toBe([
        'canAccess' => true,
        'shouldRegisterNavigation' => false,
    ]);

    Carbon::setTestNow();
})->with('physio hidden subscription-gated pages');

it('denies hidden subscription-gated pages when hard-locked', function (string $pageClass): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    traitPageTherapist(now()->subDays(5));

    expect(pageAccessSnapshot($pageClass))->toBe([
        'canAccess' => false,
        'shouldRegisterNavigation' => false,
    ]);

    Carbon::setTestNow();
})->with('physio hidden subscription-gated pages');

it('allows hidden subscription-gated pages with an active subscription window without nav registration', function (string $pageClass): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    traitPageTherapist(now()->addDays(14));

    expect(pageAccessSnapshot($pageClass))->toBe([
        'canAccess' => true,
        'shouldRegisterNavigation' => false,
    ]);

    Carbon::setTestNow();
})->with('physio hidden subscription-gated pages');

it('allows Settings during post-expiry grace and hard lockout', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    traitPageTherapist(now()->subDay());

    expect(pageAccessSnapshot(Settings::class))->toBe([
        'canAccess' => true,
        'shouldRegisterNavigation' => true,
    ]);

    traitPageTherapist(now()->subDays(5));

    expect(pageAccessSnapshot(Settings::class))->toBe([
        'canAccess' => true,
        'shouldRegisterNavigation' => true,
    ]);

    Carbon::setTestNow();
});

it('keeps Subscription reachable while hard-locked', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    traitPageTherapist(now()->subDays(5));

    expect(pageAccessSnapshot(Subscription::class))->toBe([
        'canAccess' => true,
        'shouldRegisterNavigation' => true,
    ]);

    Carbon::setTestNow();
});

it('allows trait pages with an active subscription window', function (string $pageClass): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    traitPageTherapist(now()->addDays(14));

    expect(pageAccessSnapshot($pageClass))->toBe([
        'canAccess' => true,
        'shouldRegisterNavigation' => true,
    ]);

    Carbon::setTestNow();
})->with('physio trait pages locked out');
