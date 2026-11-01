<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Actions\CancelAppointmentByPatientAction;
use App\Domains\Booking\Actions\CancelBookingRequestByPatientAction;
use App\Domains\Booking\Actions\CreateBookingRequestAction;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Models\BookingBlock;
use App\Domains\Booking\Models\BookingLocationSettings;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Models\BookingStrike;
use App\Domains\Booking\Models\BookingWorkingHours;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Livewire\BookingRequestsSheet;
use App\Filament\Physio\Livewire\PatientBookingStrikes;
use App\Filament\Physio\Livewire\PhysioSettingsBookingTab;
use App\Filament\Physio\Pages\Appointments;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

require_once __DIR__.'/Support/AcceptTestHelpers.php';
require_once __DIR__.'/Support/BookingSetupTestHelpers.php';

/*
| Spec 15.5.2, B12: every booking action a signed in user can call from the browser acts only on their
| own records. Therapist B (or patient B) calls each Livewire method with A's ids: nothing changes, and
| the answer is the same one a missing id gets, so B learns nothing about A's records.
*/

const CROSS_TENANT_MISSING_ID = 987654321;

/**
 * Therapist A with a pending request, a strike on its phone and a manual appointment; therapist B signed in.
 *
 * @return array{a: User, b: User, request: BookingRequest, appointment: AppointmentSchedule, strike: BookingStrike}
 */
function crossTenantSheetSetUp(): array
{
    [$a, [$location]] = acceptSetUp(['strike_limit' => 3], [2]);
    $request = acceptPending($a, $location);
    $appointment = availabilityAppointment($a, $location, '2026-11-05', '10:00');
    $strike = BookingStrike::query()->create([
        'therapist_id' => $a->id,
        'phone_hash' => app(BookingPhoneService::class)->parse('71 123 456')->hash,
        'appointment_schedule_id' => availabilityAppointment($a, $location, '2026-10-01', '10:00')->id,
        'created_at' => now(),
    ]);

    [$b, , [$bLocation]] = availabilityScenario();
    availabilityHours($b, $bLocation, [0, 1, 2, 3, 4, 5, 6], '08:00', '20:00');
    test()->actingAs($b);

    return ['a' => $a, 'b' => $b, 'request' => $request, 'appointment' => $appointment, 'strike' => $strike];
}

function crossTenantUnchanged(array $s): void
{
    expect($s['request']->fresh()->status)->toBe(BookingRequestStatus::Pending)
        ->and($s['request']->fresh()->decided_by)->toBeNull()
        ->and(AppointmentSchedule::query()->where('therapist_id', $s['b']->id)->count())->toBe(0)
        ->and(BookingStrike::query()->whereKey($s['strike']->id)->exists())->toBeTrue()
        ->and(AuditLog::query()->whereIn('action', ['booking_request.accepted', 'booking_request.rejected', 'booking_strike.reset'])->count())->toBe(0);
}

// ─── Pending sheet ─────────────────────────────────────────────────────────

it('opens no accept dialog for another therapist request, the same as for a missing one', function (): void {
    $s = crossTenantSheetSetUp();

    foreach ([$s['request']->id, CROSS_TENANT_MISSING_ID] as $id) {
        Livewire::test(BookingRequestsSheet::class)->call('openSheet')
            ->call('startAccept', $id)
            ->assertNotified('That request is no longer waiting.')
            ->assertSet('acceptId', null)
            ->assertDontSee('Rami Khoury');
    }

    crossTenantUnchanged($s);
});

it('never lets the browser point the accept, reject or selection at a request', function (string $property, mixed $value): void {
    $s = crossTenantSheetSetUp();

    expect(fn () => Livewire::test(BookingRequestsSheet::class)->set($property, $value($s['request']->id)))
        ->toThrow(CannotUpdateLockedPropertyException::class);

    crossTenantUnchanged($s);
})->with([
    'accept' => ['acceptId', fn (int $id) => $id],
    'reject' => ['rejectIds', fn (int $id) => [$id]],
    'selection' => ['selected', fn (int $id) => [$id]],
]);

it('rejects nothing of another therapist and answers as for a missing request', function (): void {
    $s = crossTenantSheetSetUp();

    foreach ([$s['request']->id, CROSS_TENANT_MISSING_ID] as $id) {
        Livewire::test(BookingRequestsSheet::class)->call('openSheet')
            ->call('startReject', $id)
            ->call('confirmReject')
            ->assertNotified('One request was already handled.');
    }

    crossTenantUnchanged($s);
});

it('bulk rejects nothing of another therapist and counts it with the missing ones', function (): void {
    $s = crossTenantSheetSetUp();

    Livewire::test(BookingRequestsSheet::class)->call('openSheet')
        ->call('toggleSelected', $s['request']->id)
        ->call('toggleSelected', CROSS_TENANT_MISSING_ID)
        ->call('startBulkReject')
        ->call('confirmReject')
        ->assertNotified('2 requests were already handled.');

    crossTenantUnchanged($s);
});

it('resets no strike through another therapist request, the same as through a missing one', function (): void {
    $s = crossTenantSheetSetUp();

    foreach ([$s['request']->id, CROSS_TENANT_MISSING_ID] as $id) {
        Livewire::test(BookingRequestsSheet::class)->call('openSheet')->call('resetStrikes', $id)->assertNotNotified();
    }

    crossTenantUnchanged($s);
});

// ─── Patient profile strikes ───────────────────────────────────────────────

it('never mounts or resets the strikes of another therapist patient, and cannot be pointed at one', function (): void {
    $s = crossTenantSheetSetUp();
    $theirs = createRequestPatient($s['a'], '71 123 456');
    $mine = Patient::factory()->create(['user_id' => $theirs->user_id, 'therapist_id' => $s['b']->id]);

    Livewire::test(PatientBookingStrikes::class, ['patientId' => $theirs->id])->assertNotFound();
    Livewire::test(PatientBookingStrikes::class, ['patientId' => CROSS_TENANT_MISSING_ID])->assertNotFound();

    $component = Livewire::test(PatientBookingStrikes::class, ['patientId' => $mine->id]);
    expect(fn () => $component->set('patientId', $theirs->id))->toThrow(CannotUpdateLockedPropertyException::class);

    // B's own patient with the same number: B has no strikes for it, A's stay.
    $component->call('resetStrikes')->assertNotified('This patient has no no-shows.');

    crossTenantUnchanged($s);
});

// ─── Calendar drag and resize, Save anyway ─────────────────────────────────

it('moves or resizes no appointment of another therapist and answers as for a missing one', function (string $method): void {
    $s = crossTenantSheetSetUp();
    $args = $method === 'resizeFromCalendar' ? ['2026-11-05', '11:00', 30] : ['2026-11-05', '11:00'];

    foreach ([$s['appointment']->id, CROSS_TENANT_MISSING_ID] as $id) {
        Livewire::test(Appointments::class)->call($method, $id, ...$args)
            ->assertReturned(false)
            ->assertNotified('Appointment not found.')
            ->assertSet('calendarMove', null);
    }

    $fresh = $s['appointment']->fresh();
    expect($fresh->date->toDateString().' '.substr((string) $fresh->time, 0, 5).' '.$fresh->duration)->toBe('2026-11-05 10:00 60');
})->with(['rescheduleFromCalendar', 'resizeFromCalendar']);

it('saves anyway only the move the server stored, never one the browser names', function (): void {
    $s = crossTenantSheetSetUp();
    $page = Livewire::test(Appointments::class);

    expect(fn () => $page->set('calendarMove', ['id' => $s['appointment']->id, 'date' => '2026-11-05', 'time' => '11:00', 'duration' => null]))
        ->toThrow(CannotUpdateLockedPropertyException::class);

    $page->call('saveCalendarMoveAnyway')->assertReturned(false);

    expect(substr((string) $s['appointment']->fresh()->time, 0, 5))->toBe('10:00');
});

// ─── Booking settings tab ──────────────────────────────────────────────────

/**
 * Therapist A with stored settings, an offered location with hours, a block, and a pending request inside
 * a future day; therapist B signed in with their own location.
 *
 * @return array{a: User, aLocation: App\Domains\Therapists\Models\TherapistLocation, block: BookingBlock, slug: string}
 */
function crossTenantSettingsSetUp(): array
{
    config()->set('booking.enabled', true);
    [$a, , [$aLocation]] = bookingSetupTherapist();
    Livewire::test(PhysioSettingsBookingTab::class)
        ->set('locationRows.0.offered', true)
        ->set('locationRows.0.capacity', 2)
        ->call('saveChanges')
        ->assertHasNoErrors();
    BookingWorkingHours::query()->create(['therapist_id' => $a->id, 'therapist_location_id' => $aLocation->id, 'weekday' => 1, 'start_time' => '09:00', 'end_time' => '17:00']);
    $block = BookingBlock::factory()->create([
        'therapist_id' => $a->id, 'therapist_location_id' => null, 'start_time' => null, 'end_time' => null,
        'start_date' => now()->addDays(3)->toDateString(), 'end_date' => now()->addDays(3)->toDateString(),
    ]);
    BookingRequest::factory()->create([
        'therapist_id' => $a->id, 'therapist_location_id' => $aLocation->id, 'status' => 'pending',
        'date' => now()->addDays(9)->toDateString(), 'start_time' => '10:00:00', 'expires_at' => now()->addHours(5),
    ]);
    $slug = (string) BookingSettings::query()->where('therapist_id', $a->id)->value('slug');

    bookingSetupTherapist();

    return ['a' => $a, 'aLocation' => $aLocation, 'block' => $block, 'slug' => $slug];
}

function crossTenantSettingsUnchanged(array $s): void
{
    $a = $s['a'];

    expect(BookingSettings::query()->where('therapist_id', $a->id)->value('slug'))->toBe($s['slug'])
        ->and(BookingLocationSettings::query()->where('therapist_location_id', $s['aLocation']->id)->value('capacity'))->toBe(2)
        ->and(BookingLocationSettings::query()->where('therapist_location_id', $s['aLocation']->id)->value('therapist_id'))->toBe($a->id)
        ->and(BookingWorkingHours::query()->where('therapist_location_id', $s['aLocation']->id)->count())->toBe(1)
        ->and(BookingBlock::query()->whereKey($s['block']->id)->exists())->toBeTrue()
        ->and(BookingBlock::query()->count())->toBe(1)
        ->and(BookingRequest::query()->where('therapist_id', $a->id)->where('status', 'pending')->count())->toBe(1)
        // Nobody but A wrote an audit row about A's settings or block.
        ->and(AuditLog::query()->where('user_id', '!=', $a->id)->where(fn ($q) => $q
            ->where(fn ($q) => $q->where('entity_type', 'booking_settings')->where('entity_id', BookingSettings::query()->where('therapist_id', $a->id)->value('id')))
            ->orWhere(fn ($q) => $q->where('entity_type', 'booking_block')->where('entity_id', $s['block']->id)))->count())->toBe(0);
}

it('saves no location setting on another therapist location, with the missing location answer', function (): void {
    $s = crossTenantSettingsSetUp();

    foreach ([$s['aLocation']->id, CROSS_TENANT_MISSING_ID] as $id) {
        Livewire::test(PhysioSettingsBookingTab::class)
            ->set('locationRows.0.location_id', $id)
            ->set('locationRows.0.capacity', 5)
            ->call('saveChanges')
            ->assertHasErrors(['locations'])
            ->assertSee('That location is not available. Refresh the page and pick one of your current locations.');
    }

    crossTenantSettingsUnchanged($s);
});

it('saves no weekly hours on another therapist location, with the missing location answer', function (): void {
    $s = crossTenantSettingsSetUp();

    foreach ([$s['aLocation']->id, CROSS_TENANT_MISSING_ID] as $id) {
        Livewire::test(PhysioSettingsBookingTab::class)
            ->set('locationRows.0.location_id', $id)
            ->set("hours.{$id}", [1 => [['start' => '06:00', 'end' => '07:00']]])
            ->call('saveChanges')
            ->assertSee('That location is not available. Refresh the page and pick one of your current locations.');
    }

    crossTenantSettingsUnchanged($s);
});

it('adds no block, alone or with Reject all, at another therapist location', function (string $method): void {
    $s = crossTenantSettingsSetUp();

    foreach ([$s['aLocation']->id, CROSS_TENANT_MISSING_ID] as $id) {
        Livewire::test(PhysioSettingsBookingTab::class)
            ->set('blockForm.kind', 'full_day')
            ->set('blockForm.start_date', now()->addDays(9)->toDateString())
            ->set('blockForm.end_date', now()->addDays(9)->toDateString())
            ->set('blockForm.location_id', (string) $id)
            ->call($method)
            ->assertHasErrors(['block_location_id']);
    }

    crossTenantSettingsUnchanged($s);
})->with(['submitBlock', 'confirmBlock', 'confirmBlockAndRejectRequests']);

it('deletes no block of another therapist, with the missing block answer', function (): void {
    $s = crossTenantSettingsSetUp();

    foreach ([$s['block']->id, CROSS_TENANT_MISSING_ID] as $id) {
        Livewire::test(PhysioSettingsBookingTab::class)
            ->call('deleteBlock', $id)
            ->assertHasErrors(['block'])
            ->assertSee('That block no longer exists. Refresh the page to see your current blocks.');
    }

    crossTenantSettingsUnchanged($s);
});

it('saves settings and resets the link of the signed in therapist only', function (): void {
    $s = crossTenantSettingsSetUp();

    Livewire::test(PhysioSettingsBookingTab::class)->set('form.notify_email', false)->call('saveChanges')->assertHasNoErrors();
    Livewire::test(PhysioSettingsBookingTab::class)->call('resetLink')->assertHasNoErrors();

    expect(BookingSettings::query()->where('therapist_id', $s['a']->id)->value('notify_email'))->toBeTrue();
    crossTenantSettingsUnchanged($s);
});

it('never lets the browser point the QR code or the stored state at another link', function (string $property, Closure $value): void {
    $s = crossTenantSettingsSetUp();
    $tab = Livewire::test(PhysioSettingsBookingTab::class);

    expect(fn () => $tab->set($property, $value($s)))->toThrow(CannotUpdateLockedPropertyException::class);

    $download = $tab->call('downloadQr', 'svg');
    expect($download->effects['download']['name'] ?? null)->toBe('booking-link-qr.svg')
        ->and($tab->get('currentSlug'))->not->toBe($s['slug']);
    crossTenantSettingsUnchanged($s);
})->with([
    'link' => ['currentSlug', fn (array $s) => $s['slug']],
    'switch' => ['persistedEnabled', fn () => true],
    'snapshot' => ['saved', fn () => ['form' => [], 'locations' => [], 'hours' => []]],
]);

// ─── Patient portal ────────────────────────────────────────────────────────

/**
 * Patient A with a pending request and a confirmed appointment at one therapist; patient B, a patient of
 * the same therapist on another phone, signed in.
 *
 * @return array{pending: BookingRequest, confirmed: BookingRequest, aPatient: Patient}
 */
function crossTenantPortalSetUp(): array
{
    [$therapist, [$location]] = createRequestSetUp(['max_upcoming_per_phone' => 3], [2]);
    $aPatient = createRequestPatient($therapist, '71 123 456', 'Ahmad', 'Nasser');
    $viewer = User::query()->findOrFail($aPatient->user_id);
    test()->actingAs($viewer);
    app(CreateBookingRequestAction::class)->executeForPortal(createRequestData($therapist, $location, [
        'patientType' => BookingPatientType::Returning,
        'patientId' => $aPatient->id,
        'fullName' => null,
        'ip' => '127.0.0.1',
    ]), $viewer);
    $confirmed = BookingRequest::query()->where('confirmed_directly', true)->sole();
    $pending = acceptPending($therapist, $location, '71 123 456', 'Ahmad Nasser', ['date' => '2026-11-05']);

    $bPatient = createRequestPatient($therapist, '71 999 888', 'Rima', 'Saad');
    test()->actingAs(User::query()->findOrFail($bPatient->user_id));

    return ['pending' => $pending, 'confirmed' => $confirmed, 'aPatient' => $aPatient];
}

it('cancels no request or appointment of another patient, with the missing booking answer', function (string $method): void {
    $s = crossTenantPortalSetUp();
    $id = $method === 'cancelRequest' ? $s['pending']->id : $s['confirmed']->id;

    $viewer = auth()->user();
    $cancel = $method === 'cancelRequest'
        ? app(CancelBookingRequestByPatientAction::class)
        : app(CancelAppointmentByPatientAction::class);

    foreach ([$id, CROSS_TENANT_MISSING_ID] as $target) {
        expect($cancel->executeForPortal($target, $viewer)->status)->toBe('gone');
    }

    expect($s['pending']->fresh()->status)->toBe(BookingRequestStatus::Pending)
        ->and(AppointmentSchedule::query()->sole()->status->value)->toBe('scheduled')
        ->and(AuditLog::query()->whereIn('action', ['booking_request.cancelled_by_patient', 'appointment.cancelled_by_patient'])->count())->toBe(0);
})->with(['cancelRequest', 'cancelAppointment']);

it('books nothing for another patient file, with the missing file answer', function (): void {
    $s = crossTenantPortalSetUp();
    $confirmed = $s['confirmed'];
    $viewer = auth()->user();
    $answers = [];

    foreach ([$s['aPatient']->id, CROSS_TENANT_MISSING_ID] as $patientId) {
        $answers[] = app(CreateBookingRequestAction::class)->executeForPortal(createRequestData(
            User::query()->findOrFail((int) $confirmed->therapist_id),
            \App\Domains\Therapists\Models\TherapistLocation::query()->findOrFail((int) $confirmed->therapist_location_id),
            [
                'patientType' => BookingPatientType::Returning,
                'patientId' => $patientId,
                'fullName' => null,
                'startTime' => '11:00',
                'ip' => '127.0.0.1',
            ],
        ), $viewer)->status;
    }

    expect($answers[0])->toBe($answers[1])
        ->and($answers[0])->not->toBe(\App\Domains\Booking\DTO\CreateBookingRequestResult::CONFIRMED)
        ->and(AppointmentSchedule::query()->count())->toBe(1)
        ->and(BookingRequest::query()->count())->toBe(2);
});
