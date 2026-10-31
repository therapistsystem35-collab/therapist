<?php

declare(strict_types=1);

use App\Domains\Appointments\Enums\AppointmentLinkPurpose;
use App\Domains\Appointments\Models\AppointmentLinkCode;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentLinkCodeService;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::create(2026, 7, 22, 10, 0, 0));
    $this->withoutVite();
    RateLimiter::clear('appointment-links');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

/**
 * @param  array<string, mixed>  $location
 * @return array{AppointmentSchedule, TherapistLocation|null}
 */
function linkAppointment(array $location = [], ?string $therapistPhone = '+96170999999', bool $withLocation = true): array
{
    $therapist = User::factory()->therapist()->create();
    $therapist->forceFill(['phone' => $therapistPhone])->saveQuietly();
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    $place = $withLocation ? TherapistLocation::factory()->create(array_merge([
        'therapist_profile_id' => $profile->id,
        'name' => 'Hamra',
        'address' => 'Hamra Street, Beirut',
        'phone' => '01 234 567',
        'maps_url' => 'https://maps.app.goo.gl/abc123',
        'latitude' => null,
        'longitude' => null,
    ], $location)) : null;

    $appointment = AppointmentSchedule::factory()->create([
        'therapist_id' => $therapist->id,
        'date' => '2026-08-01',
        'time' => '14:30:00',
        'therapist_location_id' => $place?->id,
    ]);

    return [$appointment, $place];
}

function linkCode(AppointmentSchedule $appointment, AppointmentLinkPurpose $purpose, ?TherapistLocation $location): string
{
    return app(AppointmentLinkCodeService::class)->codeFor($appointment, $purpose, $location);
}

// ─── /map ──────────────────────────────────────────────────────────────────

it('redirects the map button to the pasted map link', function (): void {
    [$appointment, $location] = linkAppointment();

    $this->get('/map/'.linkCode($appointment, AppointmentLinkPurpose::Map, $location))
        ->assertRedirect('https://maps.app.goo.gl/abc123')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertHeader('Referrer-Policy', 'no-referrer');
});

it('redirects the map button to coordinates when no link is pasted', function (): void {
    [$appointment, $location] = linkAppointment(['maps_url' => null, 'latitude' => 33.8938, 'longitude' => 35.5018]);

    $this->get('/map/'.linkCode($appointment, AppointmentLinkPurpose::Map, $location))
        ->assertRedirect('https://www.google.com/maps/search/?api=1&query=33.8938,35.5018');
});

it('shows the address and phone when the clinic has no map', function (): void {
    [$appointment, $location] = linkAppointment(['maps_url' => null]);

    $response = $this->get('/map/'.linkCode($appointment, AppointmentLinkPurpose::Map, $location))
        ->assertOk()
        ->assertSee('Hamra Street, Beirut')
        ->assertSee('01 234 567')
        ->assertSee('العنوان');

    expect($response->getContent())->not->toContain('appointment_schedule')
        ->and($response->getContent())->not->toContain('/'.$appointment->id.'/');
});

// ─── /contact ──────────────────────────────────────────────────────────────

it('opens a WhatsApp chat with the therapist first', function (): void {
    [$appointment, $location] = linkAppointment();

    $this->get('/contact/'.linkCode($appointment, AppointmentLinkPurpose::Contact, $location))
        ->assertRedirect('https://wa.me/96170999999');
});

it('falls back to the clinic phone when the therapist has none', function (): void {
    [$appointment, $location] = linkAppointment(['phone' => '+9611234567'], therapistPhone: null);

    $this->get('/contact/'.linkCode($appointment, AppointmentLinkPurpose::Contact, $location))
        ->assertRedirect('https://wa.me/9611234567');
});

it('shows a page when neither phone can take a chat', function (): void {
    [$appointment, $location] = linkAppointment(['phone' => null], therapistPhone: null);

    $this->get('/contact/'.linkCode($appointment, AppointmentLinkPurpose::Contact, $location))
        ->assertOk()
        ->assertSee('Hamra Street, Beirut');
});

// ─── Codes ─────────────────────────────────────────────────────────────────

it('answers unknown, wrong purpose and expired codes with the same 404', function (): void {
    [$appointment, $location] = linkAppointment();
    $map = linkCode($appointment, AppointmentLinkPurpose::Map, $location);

    $unknown = $this->get('/map/'.str_repeat('a', 22))->assertNotFound()->getContent();
    $this->get('/contact/'.$map)->assertNotFound();

    Carbon::setTestNow(Carbon::create(2026, 8, 9, 0, 0, 1));
    $expired = $this->get('/map/'.$map)->assertNotFound()->getContent();

    expect($expired)->toBe($unknown)->toContain('This link is no longer available');
});

it('stores only the hash of a code and keeps links working until 7 days after the appointment', function (): void {
    [$appointment, $location] = linkAppointment();
    $code = linkCode($appointment, AppointmentLinkPurpose::Map, $location);

    expect(AppointmentLinkCode::query()->where('code_hash', $code)->exists())->toBeFalse();

    Carbon::setTestNow(Carbon::create(2026, 8, 8, 23, 0, 0));
    $this->get('/map/'.$code)->assertRedirect();
});

it('rejects codes of the wrong shape at the route', function (): void {
    $this->get('/map/short')->assertNotFound();
    $this->get('/map/'.str_repeat('a', 23))->assertNotFound();
});

it('throttles link lookups per IP', function (): void {
    for ($i = 0; $i < 30; $i++) {
        $this->get('/map/'.str_repeat('b', 22))->assertNotFound();
    }

    $this->get('/map/'.str_repeat('b', 22))->assertStatus(429);
});

it('prunes expired codes', function (): void {
    [$appointment, $location] = linkAppointment();
    linkCode($appointment, AppointmentLinkPurpose::Map, $location);
    Carbon::setTestNow(Carbon::create(2026, 8, 10));

    $this->artisan('theralink:prune-appointment-link-codes')->assertSuccessful();

    expect(AppointmentLinkCode::query()->count())->toBe(0);
});
