<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Appointments;
use App\Filament\Physio\Pages\Dashboard;
use App\Filament\Physio\Pages\Finance\IncomeStatement;
use App\Filament\Physio\Pages\Settings;
use App\Filament\Physio\Pages\Subscription;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

function subscriptionAccessTherapist(Carbon $endsAt): User
{
    $therapist = User::factory()->therapist()->create([
        'email' => 'access.'.uniqid('', true).'@theralink.test',
        'password' => bcrypt('password'),
        'is_active' => true,
    ]);

    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
        'subscription_ends_at' => $endsAt,
    ]);

    return $therapist->fresh(['therapistProfile']);
}

it('allows full dashboard access during post-expiry grace', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $therapist = subscriptionAccessTherapist(now()->subDay());
    $this->actingAs($therapist);

    $this->get('/physio-dashboard')->assertOk();

    expect(Dashboard::canAccess())->toBeTrue()
        ->and(Dashboard::shouldRegisterNavigation())->toBeTrue()
        ->and(Settings::canAccess())->toBeTrue()
        ->and(Settings::shouldRegisterNavigation())->toBeTrue();

    Carbon::setTestNow();
});

it('redirects locked-out therapists from the dashboard to subscription', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $therapist = subscriptionAccessTherapist(
        now()->subDays(TherapistSubscriptionGuard::POST_EXPIRY_GRACE_DAYS)->subHour(),
    );
    $this->actingAs($therapist);

    $this->get('/physio-dashboard')
        ->assertRedirect(TherapistSubscriptionGuard::subscriptionPath())
        ->assertSessionHas('error', TherapistSubscriptionGuard::blockedMessage());

    Carbon::setTestNow();
});

it('allows locked-out therapists to open subscription and settings but not other pages', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $therapist = subscriptionAccessTherapist(now()->subDays(5));
    $this->actingAs($therapist);
    config(['theralink.react_preview' => false]);

    $this->get(TherapistSubscriptionGuard::subscriptionPath())->assertOk();
    $this->get('/physio-dashboard/settings')->assertOk();

    Livewire::test(Subscription::class)->assertSuccessful();
    Livewire::test(Settings::class)->assertSuccessful();

    expect(Subscription::canAccess())->toBeTrue()
        ->and(Subscription::shouldRegisterNavigation())->toBeTrue()
        ->and(Settings::canAccess())->toBeTrue()
        ->and(Settings::shouldRegisterNavigation())->toBeTrue()
        ->and(Dashboard::canAccess())->toBeFalse()
        ->and(Dashboard::shouldRegisterNavigation())->toBeFalse()
        ->and(Appointments::canAccess())->toBeFalse()
        ->and(Appointments::shouldRegisterNavigation())->toBeFalse()
        ->and(IncomeStatement::canAccess())->toBeFalse()
        ->and(IncomeStatement::shouldRegisterNavigation())->toBeFalse();

    Carbon::setTestNow();
});

it('returns 403 json for locked-out therapists on physio api routes', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $therapist = subscriptionAccessTherapist(now()->subDays(5));
    $this->actingAs($therapist);

    $this->getJson(route('physio.api.exercises'))
        ->assertForbidden()
        ->assertJson([
            'message' => TherapistSubscriptionGuard::blockedMessage(),
        ]);

    Carbon::setTestNow();
});

it('allows physio api routes during post-expiry grace', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $therapist = subscriptionAccessTherapist(now()->subDay());
    $this->actingAs($therapist);

    $this->getJson(route('physio.api.exercises'))->assertOk();

    Carbon::setTestNow();
});

it('redirects locked-out therapists to subscription on login but grace therapists to dashboard', function (): void {
    Carbon::setTestNow('2026-06-22 10:00:00');

    $graceTherapist = subscriptionAccessTherapist(now()->subDay());
    $lockedTherapist = subscriptionAccessTherapist(now()->subDays(5));

    $this->post('/login', withTurnstile([
        'email' => $graceTherapist->email,
        'password' => 'password',
    ]))->assertRedirect('/physio-dashboard');

    auth()->logout();

    $this->post('/login', withTurnstile([
        'email' => $lockedTherapist->email,
        'password' => 'password',
    ]))->assertRedirect(TherapistSubscriptionGuard::subscriptionPath());

    Carbon::setTestNow();
});
