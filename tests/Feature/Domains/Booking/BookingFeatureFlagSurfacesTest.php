<?php

declare(strict_types=1);

use App\Domains\Booking\Jobs\ExpireBookingRequestsJob;
use App\Domains\Booking\Jobs\PurgeBookingRequestDataJob;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Livewire\BookingRequestsSheet;
use App\Filament\Physio\Livewire\PhysioSettingsBookingTab;
use App\Filament\Physio\Pages\Appointments;
use App\Filament\Physio\Pages\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

require_once __DIR__.'/Support/AcceptTestHelpers.php';

/**
 * BOOKING_ENABLED=false, one test per surface (review pass, item 12). The default is off; each test
 * builds a fully set up therapist first, so "hidden" is the flag and not a missing setup.
 */
it('answers 404 on every named booking route', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);
    config()->set('booking.enabled', false);
    $slug = App\Domains\Booking\Models\BookingSettings::query()->where('therapist_id', $therapist->id)->value('slug');
    $token = app(App\Domains\Booking\Services\BookingTokenService::class)->forRequest($request->uuid);
    $seen = 0;

    foreach (Route::getRoutes() as $route) {
        if (! str_starts_with((string) $route->getName(), 'booking.')) {
            continue;
        }

        $uri = '/'.str_replace(['{slug}', '{token}', '{kind}'], [$slug, $token, 'request'], $route->uri());

        foreach (array_diff($route->methods(), ['HEAD']) as $method) {
            test()->call($method, $uri)->assertNotFound();
            $seen++;
        }
    }

    expect($seen)->toBeGreaterThanOrEqual(19);
});

it('hides the Booking tab and refuses its component', function (): void {
    acceptSetUp();
    config()->set('booking.enabled', false);

    Livewire::test(Settings::class)->assertDontSeeLivewire(PhysioSettingsBookingTab::class);
    Livewire::test(PhysioSettingsBookingTab::class)->assertNotFound();
});

it('hides the pending sheet, its button and the legend entries', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    acceptPending($therapist, $location);
    config()->set('booking.enabled', false);

    Livewire::test(Appointments::class)->assertDontSeeLivewire(BookingRequestsSheet::class)->assertDontSee('Booking request waiting')->assertDontSee('Booked by the patient through your booking link');
    Livewire::test(BookingRequestsSheet::class)->assertNotFound();
});

it('adds no pending placeholder to the calendar', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    acceptPending($therapist, $location);

    $events = fn () => Livewire::test(Appointments::class)->instance()->getCalendarEvents('2026-11-01T00:00:00', '2026-11-08T00:00:00');
    expect($events())->toHaveCount(1);

    config()->set('booking.enabled', false);
    expect($events())->toBe([]);
});

it('hides the portal page and the link on the patient home', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    $viewer = User::query()->findOrFail($patient->user_id);
    test()->actingAs($viewer);
    test()->getJson('/api/patient/home')->assertOk()->assertJsonPath('data.canBook', true);
    test()->get('/patient-dashboard/book-appointment')->assertOk();

    config()->set('booking.enabled', false);

    test()->get('/patient-dashboard/book-appointment')->assertNotFound();
    test()->getJson('/api/patient/home')->assertOk()->assertJsonPath('data.canBook', false);
});

it('hides the strikes block on the patient profile', function (): void {
    [$therapist] = acceptSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    config()->set('booking.enabled', false);

    Livewire::test(App\Filament\Physio\Livewire\PatientBookingStrikes::class, ['patientId' => $patient->id])->assertNotFound();
});

it('makes both scheduled jobs exit at once, touching no booking table', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);
    $this->travel(40)->days();
    config()->set('booking.enabled', false);
    $touched = [];
    DB::listen(function ($query) use (&$touched): void {
        if (str_contains($query->sql, 'booking_')) {
            $touched[] = $query->sql;
        }
    });

    app()->call([new ExpireBookingRequestsJob, 'handle']);
    app()->call([new PurgeBookingRequestDataJob, 'handle']);

    expect($touched)->toBe([])->and(BookingRequest::query()->findOrFail($request->id)->status->value)->toBe('pending');
});

it('is off by default in the shipped config and .env.example', function (): void {
    expect(file_get_contents(base_path('config/booking.php')))->toContain("env('BOOKING_ENABLED', false)")
        ->and(file_get_contents(base_path('.env.example')))->toMatch('/^BOOKING_ENABLED=false$/m');
});
