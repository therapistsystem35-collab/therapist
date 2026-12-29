<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Actions\CancelAppointmentByPatientAction;
use App\Domains\Booking\Actions\ChangeAppointmentByPatientAction;
use App\Domains\Booking\DTO\ManageChangeResult;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Services\BookingOpenState;
use App\Domains\Settings\Models\AdminSetting;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Users\Models\User;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';
require_once __DIR__.'/Support/AcceptTestHelpers.php';
require_once __DIR__.'/Support/BookingCodeTestHelpers.php';

/*
 * The platform pause of online booking (admin Settings, Online booking). Nothing new starts; what is
 * already booked or waiting keeps working.
 */

function platformPause(bool $paused = true): void
{
    app(AdminSettingService::class)->getOrCreate()->update(['online_booking_enabled' => ! $paused]);
}

/** A returning patient booked directly, Wed 4 Nov 10:00: the appointment and its manage token. */
function platformPauseBooked(): array
{
    [$therapist, $locations] = createRequestSetUp(['cancel_cutoff_hours' => 24], [1, 1]);
    $patient = createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456');
    $result = createRequestSubmit($therapist, $locations[0], ['patientType' => BookingPatientType::Returning, 'bookingCode' => bookingCodeFor($patient), 'fullName' => null, 'startTime' => '10:00']);
    expect($result->status)->toBe('confirmed');

    return [$locations[0], AppointmentSchedule::query()->findOrFail($result->appointmentId), $result->plainToken];
}

it('is not paused by default, and pausing needs the booking feature on', function (): void {
    config()->set('booking.enabled', true);
    expect(app(BookingOpenState::class)->platformPaused())->toBeFalse();

    platformPause();
    expect(app(BookingOpenState::class)->platformPaused())->toBeTrue();

    config()->set('booking.enabled', false);
    expect(app(BookingOpenState::class)->platformPaused())->toBeFalse();
});

it('shows "back soon" on the start URL and every step, GET and POST, in both languages', function (string $lang): void {
    [, $locations, $slug] = publicFlowSetUp();
    platformPause();

    foreach (['', '/location', '/time', '/details', '/code', '/review', '/done'] as $step) {
        $response = $this->get("/book/{$slug}{$step}?lang={$lang}")->assertOk();

        expect(bookingScreen($response)['screen'])->toBe('closed')
            ->and(bookingProps($response)['closedKind'])->toBe('paused');
    }

    foreach (['/type' => ['patient_type' => 'new'], '/location' => ['location_id' => $locations[0]->id], '/details' => [], '/review' => ['consent' => '1']] as $step => $body) {
        $response = $this->post("/book/{$slug}{$step}?lang={$lang}", $body)->assertOk();
        expect(bookingScreen($response)['screen'])->toBe('closed');
    }
})->with(['en', 'ar']);

it('opens the link again when the pause is lifted', function (): void {
    [, , $slug] = publicFlowSetUp();
    platformPause();
    expect(bookingScreen($this->get("/book/{$slug}"))['screen'])->toBe('closed');

    platformPause(false);
    expect(bookingScreen($this->get("/book/{$slug}"))['screen'])->toBe('landing');
});

it('creates nothing when a booking is submitted while paused', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    createRequestPhone($therapist, '71 123 456');
    platformPause();

    $result = createRequestSubmit($therapist, $location, ['fullName' => 'Rami Khoury']);

    expect($result->status)->toBe('closed')
        ->and(BookingRequest::query()->count())->toBe(0);
});

it('keeps the manage link: the page opens and the appointment can be cancelled, but not moved', function (): void {
    [$location, $appointment, $token] = platformPauseBooked();
    $change = app(ChangeAppointmentByPatientAction::class);
    $props = fn (): array => bookingProps($this->get("/booking/{$token}")->assertOk());
    expect($props()['screen']['change'])->toBeTrue();

    platformPause();

    expect($props()['screen']['change'])->toBeFalse()
        ->and($props()['screen']['cancelAppointment'])->toBeTrue()
        ->and($change->execute($token, (int) $location->id, '2026-11-04', '14:00')->status)->toBe(ManageChangeResult::NOT_ALLOWED)
        ->and(substr((string) $appointment->refresh()->time, 0, 5))->toBe('10:00');

    $cancelled = app(CancelAppointmentByPatientAction::class)->execute($token);
    expect($cancelled->cancelled())->toBeTrue()
        ->and(AppointmentSchedule::query()->findOrFail($appointment->id)->status)->toBe(AppointmentStatus::Cancelled);
});

it('lets the therapist still see and accept the requests already waiting', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);
    platformPause();

    $rows = $this->getJson('/api/physio/booking-requests')->assertOk()->json('data.rows');
    $row = collect($rows)->firstOrFail(fn (array $row): bool => EncryptedId::decode((string) $row['id']) === (int) $request->id);

    $this->postJson('/api/physio/booking-requests/'.rawurlencode(EncryptedId::encode((int) $request->id)).'/accept', [
        'choice' => $row['accept']['choices'][0]['value'],
        'full_name' => 'Rami Khoury',
    ])->assertOk();

    expect($request->refresh()->status)->toBe(BookingRequestStatus::Accepted);
});

it('closes the therapist Booking settings and tells the settings page', function (): void {
    [$therapist] = acceptSetUp();
    platformPause();

    $this->getJson('/api/physio/settings')->assertOk()->assertJsonPath('data.booking_paused', true);
    $this->getJson('/api/physio/settings/booking')->assertStatus(423);
    $this->putJson('/api/physio/settings/booking', ['locations' => [], 'hours' => []])->assertStatus(423);

    expect(BookingSettings::query()->where('therapist_id', $therapist->id)->value('enabled'))->toBeTrue();

    platformPause(false);
    $this->getJson('/api/physio/settings')->assertOk()->assertJsonPath('data.booking_paused', false);
    $this->getJson('/api/physio/settings/booking')->assertOk();
});

it('hides booking in the patient portal and says it is back soon', function (): void {
    [$therapist] = createRequestSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    $this->actingAs(User::query()->findOrFail($patient->user_id));
    $this->getJson('/api/patient/home')->assertOk()->assertJsonPath('data.canBook', true);

    platformPause();

    $this->getJson('/api/patient/home')->assertOk()->assertJsonPath('data.canBook', false);
    $this->getJson('/api/patient/booking/options')->assertOk()
        ->assertJsonPath('data.therapists', [])
        ->assertJsonPath('data.copy.noneTitle', 'Online booking will be back soon');
    $this->getJson('/api/patient/booking/mine')->assertOk();
});

it('is switched from the admin settings, saved and audited', function (): void {
    config()->set('booking.enabled', true);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->getJson('/api/admin/settings')->assertOk()->assertJsonPath('data.general.online_booking_enabled', true);

    $this->actingAs($admin)->putJson('/api/admin/settings/general', [
        'maintenance_mode' => false,
        'plans_purchase_enabled' => true,
        'whatsapp_reminders_enabled' => true,
        'login_turnstile_enabled' => true,
        'online_booking_enabled' => false,
    ])->assertOk()->assertJsonPath('data.online_booking_enabled', false);

    expect(AdminSetting::query()->find(1)?->online_booking_enabled)->toBeFalse()
        ->and(app(BookingOpenState::class)->platformPaused())->toBeTrue();
    $this->assertDatabaseHas('audit_logs', ['action' => 'settings.updated']);
});
